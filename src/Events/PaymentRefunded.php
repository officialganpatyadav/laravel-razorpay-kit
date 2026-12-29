<?php

namespace RazorpayKit\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RazorpayKit\Models\Payment;

/** Money was refunded, fully or partly. */
class PaymentRefunded
{
    use Dispatchable, SerializesModels;

    public function __construct(public Payment $payment) {}
}
