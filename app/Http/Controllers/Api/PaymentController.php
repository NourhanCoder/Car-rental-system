<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\PaymobService;
use App\Traits\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    use ApiResponse;

    protected PaymobService $paymobService;

    public function __construct(PaymobService $paymobService)
    {
        $this->paymobService = $paymobService;
    }

    /**
     * Initiate payment for a booking
     */
    public function pay(Request $request, Booking $booking): JsonResponse
    {
        // 1. Authorization check
        if ($booking->user_id !== $request->user()->id) {
            return $this->errorResponse('Unauthorized access to this booking.', 403);
        }

        // 2. Only pending bookings can be paid
        if (! $booking->isPayable()) {
            return $this->errorResponse('This booking can no longer be paid.', 400);
        }

        // 3. Ensure User Billing Profile is Complete
        $user = $request->user();
        if (empty($user->phone) || empty($user->full_name)) {
            return $this->errorResponse('Please complete your neccessary profile data before proceeding to payment.', 422);
        }

        try {
            $paymentData = $this->paymobService->getCheckoutDetails($booking);

            return $this->successResponse(
                $paymentData,
                'Payment link generated successfully.'
            );
        } catch (Exception $e) {
            // Return a 500 error if any issue occurs while connecting to Paymob
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Handle Paymob Callback / Webhook
     */
    public function callback(Request $request): JsonResponse
    {
        if (! $this->paymobService->isValidCallback($request->query())) {
            return $this->errorResponse('Untrusted operation (HMAC Mismatch).', 400);
        }

        // Extract key request data
        $success          = $request->query('success');
        $transactionId    = $request->query('id');
        $amountCents      = $request->query('amount_cents');

        // "order" is covered by the signature, so it cannot be changed in the URL
        $paymobOrderId = $request->query('order');

        $booking = filled($paymobOrderId)
            ? Booking::where('paymob_order_id', $paymobOrderId)->first() : null;

        if (!$booking) {
            return $this->errorResponse('Booking not found.', 404);
        }

        $existingPayment = Payment::where('transaction_id', $transactionId)->first();

        if ($existingPayment) {
            return $existingPayment->status === 'success'
                ? $this->successResponse(null, 'Payment already recorded.')
                : $this->errorResponse('Payment failed.', 400);
        }

        if ($success === 'true') {
            //reject payments whose amount does not match the booking total
            if ((int) $amountCents !== $this->paymobService->calculateAmountInCents($booking)) {
                Log::warning("Paid amount mismatch for booking {$booking->id}.", $request->query());
                return $this->errorResponse('Paid amount does not match the booking total.', 400);
            }
            $booking->update([
                'status' => BookingStatus::CONFIRMED->value,
            ]);

            Payment::create([
                'booking_id'      => $booking->id,
                'user_id'         => $booking->user_id,
                'transaction_id'  => $transactionId,
                'payment_gateway' => 'paymob',
                'amount'          => $amountCents / 100,
                'payment_type'    => 'card',
                'status'          => 'success',
                'payload'         => $request->all(), // the model's "array" cast converts it to JSON by itself
            ]);

            return $this->successResponse(null, 'Payment completed and booking confirmed successfully.');
        }

        // Handle payment failure
        $booking->update([
            'status' => BookingStatus::CANCELLED->value,
        ]);

        Payment::create([
            'booking_id'      => $booking->id,
            'user_id'         => $booking->user_id,
            'transaction_id'  => $transactionId,
            'payment_gateway' => 'paymob',
            'amount'          => $amountCents / 100,
            'payment_type'    => 'card',
            'status'          => 'failed',
            'payload'         => $request->all(), // the model's "array" cast converts it to JSON by itself
        ]);

        return $this->errorResponse('Payment failed.', 400);
    }
}
