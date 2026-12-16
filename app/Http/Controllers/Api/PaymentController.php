<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\PaymentCallbackException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\PaymentService;
use App\Services\PaymobService;
use App\Traits\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    use ApiResponse;

    protected PaymobService $paymobService;
    protected PaymentService $paymentService;

    public function __construct(PaymobService $paymobService, PaymentService $paymentService)
    {
        $this->paymobService = $paymobService;
        $this->paymentService = $paymentService;
    }

    /**
     * Initiate payment for a booking
     */
    public function pay(Request $request, Booking $booking): JsonResponse
    {
        $user = $request->user();

        // 1. Only the owner can pay
        if ($user->cannot('pay', $booking)) {
            return $this->errorResponse('Unauthorized access to this booking.', 403);
        }

        // 2. Only pending bookings can be paid
        if (! $booking->isPayable()) {
            return $this->errorResponse('This booking can no longer be paid.', 400);
        }

        // 3. The billing profile must be complete
        if (! $user->hasBillingProfile()) {
            return $this->errorResponse('Please complete your phone and name before proceeding to payment.', 422);
        }

        try {
            $paymentData = $this->paymobService->getCheckoutDetails($booking);

            return $this->successResponse(
                $paymentData,
                'Payment link generated successfully.'
            );
        } catch (Exception $e) {
            report($e); // the real error is written in storage/logs/laravel.log
            // Return a 500 error if any issue occurs while connecting to Paymob
            return $this->errorResponse('Could not start the payment. Please try again later.', 500);
        }
    }

    /**
     * Handle Paymob Callback / Webhook
     */
    public function callback(Request $request): JsonResponse
    {
        try {
            $payment = $this->paymentService->handleCallback($request->query());
        } catch (PaymentCallbackException $e) {
            // the exception carries the message and the HTTP code (400 or 404)
            return $this->errorResponse($e->getMessage(), $e->getCode());
        }

        if ($payment->status === 'success') {
            if (! $payment->booking->isConfirmed()) {
                 return $this->errorResponse('Payment received, but the booking could not be confirmed. Please contact support.', 409);
            }
            // wasRecentlyCreated is true only when this request created the payment
            $message = $payment->wasRecentlyCreated
                ? 'Payment completed and booking confirmed successfully.'
                : 'Payment already recorded.';

            return $this->successResponse(null, $message);
        }

        return $this->errorResponse('Payment failed.', 400);
    }
}
