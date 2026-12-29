<?php

namespace RazorpayKit;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Models\Payment;

/** Add this to the model people pay for: an order, a booking, an invoice. */
trait HasRazorpayPayments
{
    public function razorpayPayments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    /**
     * Starts a payment for this model. Safe to call on every page load:
     * an unpaid order for the same amount is reused.
     */
    public function payWithRazorpay(int $paise, ?string $description = null, array $prefill = [], ?string $successUrl = null, ?string $failureUrl = null, bool $invoice = false, array $tax = []): Payment
    {
        return app(Razorpay::class)->charge($paise, $this, $description, $prefill, $successUrl, $failureUrl, invoice: $invoice, tax: $tax);
    }

    /** Fully refunded payments do not count. */
    public function hasPaidWithRazorpay(): bool
    {
        return $this->razorpayPayments()
            ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded])
            ->exists();
    }
}
