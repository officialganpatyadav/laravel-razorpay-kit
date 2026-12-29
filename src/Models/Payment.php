<?php

namespace RazorpayKit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\URL;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Razorpay;

/**
 * @property string $id
 * @property string $order_id
 * @property string|null $payment_id
 * @property int $amount In paise
 * @property int $amount_refunded In paise
 * @property PaymentStatus $status
 */
class Payment extends Model
{
    use HasUlids;

    protected $table = 'razorpay_payments';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'integer',
        'amount_refunded' => 'integer',
        'status' => PaymentStatus::class,
        'prefill' => 'array',
        'tax' => 'array',
        'paid_at' => 'datetime',
    ];

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isPaid(): bool
    {
        return $this->status->wasPaid();
    }

    /** Refunds everything that is left, or the given amount in paise. */
    public function refund(?int $paise = null): static
    {
        app(Razorpay::class)->refund($this, $paise);

        return $this;
    }

    /** Asks Razorpay for the current state and updates this row. */
    public function sync(): static
    {
        app(Razorpay::class)->sync($this);

        return $this;
    }

    /** The link of the Razorpay invoice. Asks Razorpay, so call it after the payment, not in a list. */
    public function invoiceUrl(): ?string
    {
        return app(Razorpay::class)->invoiceUrl($this);
    }

    /** A page with the payment, its GST and its refunds. Signed, so only people with the link can open it. */
    public function receiptUrl(): string
    {
        // Relative, so the signature also holds behind a proxy or tunnel.
        return url(URL::signedRoute('razorpay.receipt', $this, absolute: false));
    }

    /** "₹499.00" for INR, "USD 4.99" otherwise. */
    public function formattedAmount(): string
    {
        return self::money($this->amount, $this->currency);
    }

    public static function money(int $amount, string $currency = 'INR'): string
    {
        if ($currency !== 'INR') {
            return $currency.' '.number_format($amount / 100, 2);
        }

        // Indian digit grouping: 12,34,567.00
        [$rupees, $paise] = [intdiv($amount, 100), $amount % 100];
        $head = substr((string) $rupees, 0, -3);
        $tail = substr((string) $rupees, -3);
        $head = $head === '' ? '' : preg_replace('/\B(?=(\d{2})+$)/', ',', $head).',';

        return sprintf('₹%s%s.%02d', $head, $tail, $paise);
    }
}
