<?php

namespace RazorpayKit\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \RazorpayKit\Models\Payment charge(int $paise, ?\Illuminate\Database\Eloquent\Model $for = null, ?string $description = null, array $prefill = [], ?string $successUrl = null, ?string $failureUrl = null, ?string $currency = null, bool $invoice = false, array $tax = [])
 * @method static \RazorpayKit\Models\Payment sync(\RazorpayKit\Models\Payment $payment)
 * @method static \RazorpayKit\Models\Payment refund(\RazorpayKit\Models\Payment $payment, ?int $paise = null)
 * @method static int toPaise(int|float|string $rupees)
 * @method static bool simulating()
 *
 * @see \RazorpayKit\Razorpay
 */
class Razorpay extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RazorpayKit\Razorpay::class;
    }
}
