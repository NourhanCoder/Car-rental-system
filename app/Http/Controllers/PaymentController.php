<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentCallbackException;
use App\Models\Booking;
use App\Services\PaymentService;
use App\Services\PaymobService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    protected PaymobService $paymobService;
    protected PaymentService $paymentService;

    public function __construct(PaymobService $paymobService, PaymentService $paymentService)
    {
        $this->paymobService = $paymobService;
        $this->paymentService = $paymentService;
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
        try {
            $payment = $this->paymentService->handleCallback($request->query());
        } catch (PaymentCallbackException $e) {
            return redirect()->route('listingcars')->with('error', $e->getMessage());
        }

        // wasRecentlyCreated is true only when this request created the payment
        if ($payment->status === 'success') {
            // Money arrived but the booking could not be confirmed (it expired before the payment)
            if (! $payment->booking->isConfirmed()) {
                return redirect()->route('listingcars')
                    ->with('error', 'Your payment was received, but the booking could not be confirmed. Please contact support.');
            }
            // wasRecentlyCreated is true only when this request created the payment
            $message = $payment->wasRecentlyCreated
                ? 'Payment completed and reservation confirmed successfully!'
                : 'This payment was already recorded.';

            return redirect()->route('listingcars')->with('success', $message);
        }

        $message = $payment->wasRecentlyCreated
            ? 'Payment failed, please try again.'
            : 'This payment attempt failed.';

        $redirect = redirect()->route('listingcars')->with('error', $message);

        // The booking is still pending, so the customer can try to pay again
        if ($payment->booking->isPayable()) {
            $redirect->with('retry_url', route('payment.checkout', $payment->booking));
        }

        return $redirect;
    }
}
