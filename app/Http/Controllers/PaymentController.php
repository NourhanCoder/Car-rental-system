<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\PaymobService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    protected PaymobService $paymobService;

    public function __construct(PaymobService $paymobService)
    {
        $this->paymobService = $paymobService;
    }


    //Execute the three steps (Auth -> Order -> Payment Key).
    public function checkout(Request $request, Booking $booking)
    {
        Gate::authorize('pay', $booking);

        // Only pending bookings can be paid
        if (! $booking->isPayable()) {
            return redirect()->route('listingcars')->with('error', 'This booking can no longer be paid.');
        }

        //for checking the required user's info
        if (! $request->user()->hasBillingProfile()) {
            return redirect()->route('profile.edit')
                ->with('error', 'Please complete your name and phone before paying.');
        }
        $iframeUrl = $this->paymobService->checkout($booking);

        return view('payment.iframe', compact('iframeUrl', 'booking'));
    }


    public function callback(Request $request)
    {
        if (! $this->paymobService->isValidCallback($request->query())) {
            return redirect()->route('listingcars')->with('error', 'Untrusted operation (HMAC Mismatch).');
        }

        // 5. Handle payment result (success or failure)
        $success = $request->query('success');
        $transactionId = $request->query('id');
        $amountCents = $request->query('amount_cents');

        // "order" is covered by the signature, so it cannot be changed in the URL
        $paymobOrderId = $request->query('order');

        $booking = filled($paymobOrderId)
            ? Booking::where('paymob_order_id', $paymobOrderId)->first() : null;

        if (!$booking) {
            return redirect()->route('listingcars')->with('error', 'Booking not found.');
        }

        $existingPayment = Payment::where('transaction_id', $transactionId)->first();

        if ($existingPayment) {
            return $existingPayment->status === 'success'
                ? redirect()->route('listingcars')->with('success', 'This payment was already recorded.')
                : redirect()->route('listingcars')->with('error', 'This payment attempt failed.');
        }

        if ($success === 'true') {
            //reject payments whose amount does not match the booking total
            if ((int) $amountCents !== $this->paymobService->calculateAmountInCents($booking)) {
                Log::warning("Paid amount mismatch for booking {$booking->id}.", $request->query());
                return redirect()->route('listingcars')
                    ->with('error', 'Paid amount does not match the booking total. Please contact support.');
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

            return redirect()->route('listingcars')->with('success', 'Payment completed and reservation confirmed successfully!');
        }

        // failed payment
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

        return redirect()->route('listingcars')->with('error', 'Payment failed, please try again.');
    }
}
