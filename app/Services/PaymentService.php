<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\PaymentCallbackException;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Enums\PaymentStatus;

class PaymentService
{
    public function __construct(protected PaymobService $paymobService) {}

    /**
     * Process the result Paymob sends after a payment attempt.
     * Returns the recorded payment, or throws when the request must be rejected.
     */
    public function handleCallback(array $data): Payment
    {
        // 1. The request must really come from Paymob
        if (! $this->paymobService->isValidCallback($data)) {
            throw new PaymentCallbackException('Untrusted operation (HMAC Mismatch).', 400);
        }

        //Find the booking by Paymob's order id ("order" is covered by the signature)
        $paymobOrderId = $data['order'] ?? null;

        //early return/guard to avoid opening trans if the orderId is null
        if (blank($paymobOrderId)) {
            throw new PaymentCallbackException('Booking not found.', 404);
        }

        //steps 2 to 5 are saved together, or none of them is saved
        return DB::transaction(function () use ($data, $paymobOrderId) {

            // 2. Find the booking and lock its row: a second request for the same booking waits here
            $booking = Booking::where('paymob_order_id', $paymobOrderId)
                ->lockForUpdate()->first();

            if (! $booking) {
                throw new PaymentCallbackException('Booking not found.', 404);
            }

            // 3. Same callback received twice: return the payment recorded the first time
            $transactionId = $data['id'] ?? null;
            $existingPayment = Payment::where('transaction_id', $transactionId)->first();

            if ($existingPayment) {
                return $existingPayment;
            }

            $isSuccess   = ($data['success'] ?? null) === 'true';
            $amountCents = (int) ($data['amount_cents'] ?? 0);

            // 4. The paid amount must match the booking total
            if ($isSuccess && $amountCents !== $this->paymobService->calculateAmountInCents($booking)) {
                Log::warning("Paid amount mismatch for booking {$booking->id}.", $data);
                throw new PaymentCallbackException('Paid amount does not match the booking total.', 400);
            }

            // 5. A failed payment does not cancel the booking: the customer can try again,
           // and the scheduled command cancels it if it stays unpaid
            if ($isSuccess) {
                if ($booking->isPayable()) {
                   $booking->update(['status' => BookingStatus::CONFIRMED]);
                } else {
                    // The money arrived but the booking cannot be confirmed (expired or already confirmed)
                    Log::warning("Payment {$transactionId} succeeded but booking {$booking->id} is {$booking->status->value}: needs a manual review or refund.");
                }
                
            }

            return Payment::create([
                'booking_id'      => $booking->id,
                'user_id'         => $booking->user_id,
                'transaction_id'  => $transactionId,
                'payment_gateway' => 'paymob',
                'amount'          => $amountCents / 100,
                'payment_type'    => 'card',
                'status'          => $isSuccess ? PaymentStatus::SUCCESS : PaymentStatus::FAILED,
                'payload'         => $data,
            ]);
        });
    }
}
