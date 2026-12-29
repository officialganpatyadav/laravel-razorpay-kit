<?php

namespace RazorpayKit\Http;

use Illuminate\Http\JsonResponse;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Models\Payment;
use Throwable;

/**
 * The button asks this when Checkout is closed without a result. The customer may
 * have paid in a bank or UPI app already, so the page should not say "pay again".
 */
class StatusController
{
    public function __invoke(Payment $payment): JsonResponse
    {
        try {
            $payment->sync();
        } catch (Throwable $e) {
            report($e);
        }

        $moveOn = $payment->isPaid() || $payment->status->inProgress();

        return response()->json([
            'status' => $payment->status->value,
            'url' => $moveOn ? CallbackController::withPayment($payment->success_url ?? url('/'), $payment) : null,
        ])->header('Cache-Control', 'no-store');
    }
}
