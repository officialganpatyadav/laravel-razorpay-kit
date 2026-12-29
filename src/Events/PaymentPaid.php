<?php

namespace RazorpayKit\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RazorpayKit\Models\Payment;

/** The money is captured. Fires once per payment: fulfil the order here. */
class PaymentPaid
{
    use Dispatchable, SerializesModels;

    public function __construct(public Payment $payment) {}
}
