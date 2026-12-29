<?php

namespace RazorpayKit\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RazorpayKit\Models\Payment;

/** An attempt failed. The customer may still pay the same order. */
class PaymentFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(public Payment $payment) {}
}
