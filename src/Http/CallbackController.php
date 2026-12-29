<?php

namespace RazorpayKit\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Models\Payment;
use RazorpayKit\Razorpay;
use RazorpayKit\Signature;
use Throwable;

/**
 * Where the browser lands after Checkout. Has no session or CSRF check, because the
 * signature proves where the data came from and the post can come from razorpay.com.
 */
class CallbackController
{
    public function __invoke(Request $request, Payment $payment, Razorpay $razorpay): RedirectResponse
    {
        $paymentId = $request->input('razorpay_payment_id');

        $verified = is_string($paymentId) && Signature::valid(
            $this->signedText($request, $payment, $paymentId),
            $request->input('razorpay_signature'),
            $razorpay->keySecret(),
        );

        if (is_string($paymentId) && ! $verified) {
            Log::warning('Razorpay callback with an invalid signature.', ['payment' => $payment->id]);
        }

        try {
            $razorpay->sync($payment);
        } catch (Throwable $e) {
            // The money may be safe at Razorpay already. The webhook or razorpay:reconcile finishes the job.
            report($e);
            $payment->refresh();
        }

        if ($verified && ! $payment->isPaid()) {
            Payment::query()->whereKey($payment->id)
                ->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending, PaymentStatus::Failed])
                ->update(['status' => PaymentStatus::Authorized, 'payment_id' => $paymentId]);
        }

        $reason = $request->input('error.description');
        if (! $verified && is_string($reason) && $reason !== '') {
            // Razorpay can take a while to mark an attempt as failed, so keep what the browser
            // was told, for display only. No event fires, and a real payment clears it.
            $code = $request->input('error.code');
            Payment::query()->whereKey($payment->id)
                ->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending])
                ->update([
                    'status' => PaymentStatus::Failed,
                    // Empty until Razorpay confirms it, so PaymentFailed can still fire then.
                    'payment_id' => null,
                    'error_code' => is_string($code) ? Str::limit($code, 100, '') : null,
                    'error_description' => Str::limit($reason, 250),
                ]);
        }

        $url = $verified || $payment->isPaid()
            ? ($payment->success_url ?? url('/'))
            : ($payment->failure_url ?? $payment->success_url ?? url('/'));

        return redirect()->to(self::withPayment($url, $payment), 303);
    }

    /** The order id and the receipt come from our database, never from the browser. */
    private function signedText(Request $request, Payment $payment, string $paymentId): string
    {
        $invoiceId = $request->input('razorpay_invoice_id');

        // Invoices are signed differently. The receipt is our payment id, so a signature
        // for someone else's invoice does not fit, and only "paid" is accepted.
        return is_string($invoiceId) && $invoiceId !== ''
            ? "{$invoiceId}|{$payment->id}|paid|{$paymentId}"
            : "{$payment->order_id}|{$paymentId}";
    }

    public static function withPayment(string $url, Payment $payment): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').'payment='.$payment->id;
    }
}
