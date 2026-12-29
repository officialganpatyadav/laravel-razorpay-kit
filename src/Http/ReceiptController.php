<?php

namespace RazorpayKit\Http;

use Illuminate\Contracts\View\View;
use RazorpayKit\Client;
use RazorpayKit\Models\Payment;

/** A page for the customer: what was paid, the GST in it and what was refunded. The link is signed. */
class ReceiptController
{
    public function __invoke(Payment $payment, Client $client): View
    {
        abort_unless($payment->isPaid(), 404);

        // Also shows refunds made in the Dashboard if their webhook was missed.
        rescue(fn () => $payment->sync());
        $refunds = $payment->amount_refunded
            ? rescue(fn () => $client->refunds($payment->payment_id), [])
            : [];

        return view('razorpay::receipt', [
            'payment' => $payment,
            'tax' => $payment->tax,
            'refunds' => array_filter($refunds, fn (array $refund) => ($refund['status'] ?? null) !== 'failed'),
        ]);
    }
}
