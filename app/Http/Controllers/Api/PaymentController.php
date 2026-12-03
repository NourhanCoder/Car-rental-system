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
use Illuminate\Support\Facades\Log;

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
        try {
            $payment = $this->paymentService->handleCallback($request->query());
        } catch (PaymentCallbackException $e) {
            // the exception carries the message and the HTTP code (400 or 404)
            return $this->errorResponse($e->getMessage(), $e->getCode());
        }

        if ($payment->status === 'success') {
            // wasRecentlyCreated is true only when this request created the payment
            $message = $payment->wasRecentlyCreated
                ? 'Payment completed and booking confirmed successfully.'
                : 'Payment already recorded.';

            return $this->successResponse(null, $message);
        }

        return $this->errorResponse('Payment failed.', 400);
    }
}
