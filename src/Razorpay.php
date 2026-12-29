<?php

namespace RazorpayKit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Events\PaymentFailed;
use RazorpayKit\Events\PaymentPaid;
use RazorpayKit\Events\PaymentRefunded;
use RazorpayKit\Exceptions\RazorpayException;
use RazorpayKit\Models\Payment;

class Razorpay
{
    public function __construct(protected Client $client) {}

    /**
     * Creates a Razorpay order and a local payment row.
     *
     * With $for, an unpaid order for the same model and amount is reused,
     * so refreshing the checkout page does not pile up orders.
     *
     * With a GST rate, in config or $tax, the GST is saved for the receipt. See receiptUrl().
     * If razorpay.tax.inclusive is false, it is added to $paise first.
     *
     * With $invoice, Razorpay makes an invoice for the order. See invoiceUrl().
     *
     * @param  array{name?: string, email?: string, contact?: string}  $prefill
     * @param  array{rate?: int|float|string|null, code?: string|null, customer_gstin?: string|null, customer_state?: string|null}  $tax
     */
    public function charge(int $paise, ?Model $for = null, ?string $description = null, array $prefill = [], ?string $successUrl = null, ?string $failureUrl = null, ?string $currency = null, bool $invoice = false, array $tax = []): Payment
    {
        if ($paise < 100) {
            throw new InvalidArgumentException("Amount must be at least 100 paise (₹1), got {$paise}. Use Razorpay::toPaise() to convert rupees.");
        }

        $tax = Tax::details($tax);
        if ($tax && ! config('razorpay.tax.inclusive', true)) {
            $paise = Tax::add($paise, $tax['rate']);
        }

        $currency = strtoupper($currency ?? config('razorpay.currency'));
        $details = [
            'description' => $description,
            'prefill' => array_filter($prefill) ?: null,
            'success_url' => $successUrl,
            'failure_url' => $failureUrl,
        ] + ($tax ? ['tax' => $tax] : []);

        // Keys are part of the match: a test order does not exist in live mode.
        $existing = $for ? Payment::query()
            ->where('payable_type', $for->getMorphClass())
            ->where('payable_id', $for->getKey())
            ->where('key_id', $this->keyId())
            ->where(['amount' => $paise, 'currency' => $currency])
            ->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending, PaymentStatus::Failed])
            ->latest()->latest('id')->first() : null;

        if ($existing) {
            $existing->update($details);

            return $existing;
        }

        $notes = array_filter([
            'payable' => $for ? class_basename($for).' #'.$for->getKey() : null,
        ]) ?: (object) [];
        $id = (new Payment)->newUniqueId();
        $orderId = $invoice
            ? $this->createInvoice($id, $paise, $currency, $description, $prefill, $notes)
            : $this->client->createOrder(['amount' => $paise, 'currency' => $currency, 'notes' => $notes])['id'];

        return Payment::create($details + [
            'id' => $id,
            'payable_type' => $for?->getMorphClass(),
            'payable_id' => $for?->getKey(),
            'key_id' => $this->keyId(),
            'order_id' => $orderId,
            'amount' => $paise,
            'currency' => $currency,
            'status' => PaymentStatus::Created,
        ]);
    }

    /**
     * The invoice has to exist before the payment. One made afterwards is unpaid,
     * and its link would ask the customer for the money again.
     */
    protected function createInvoice(string $receipt, int $paise, string $currency, ?string $description, array $prefill, array|object $notes): string
    {
        return $this->client->createInvoice([
            'type' => 'invoice',
            // Part of the signature the browser brings back, so it ties the invoice to this payment.
            'receipt' => $receipt,
            'currency' => $currency,
            'customer' => array_filter($prefill) + ['name' => 'Customer'],
            'line_items' => [['name' => $description ?: 'Payment', 'amount' => $paise, 'currency' => $currency, 'quantity' => 1]],
            // Razorpay would send its "please pay" message. The customer is already paying.
            'sms_notify' => false,
            'email_notify' => false,
            'notes' => $notes,
        ])['order_id'];
    }

    /** The link of the paid invoice. Null if the payment was started without an invoice. */
    public function invoiceUrl(Payment $payment): ?string
    {
        $invoiceId = collect($this->client->orderPayments($payment->order_id))->firstWhere('id', $payment->payment_id)['invoice_id'] ?? null;

        return $invoiceId ? $this->client->invoice($invoiceId)['short_url'] ?? null : null;
    }

    /**
     * Copies the real state from Razorpay. The browser callback, webhooks and
     * razorpay:reconcile all end here, so order and repeats do not matter.
     */
    public function sync(Payment $payment): Payment
    {
        $attempts = collect($this->client->orderPayments($payment->order_id));
        $latest = $attempts->firstWhere('captured', true)
            ?? $attempts->firstWhere('status', 'authorized')
            ?? $attempts->sortByDesc('created_at')->first();

        if ($latest && $latest['status'] === 'authorized' && config('razorpay.capture')) {
            $latest = $this->capture($payment, $latest);
        }

        return $latest ? $this->apply($payment, $latest) : $payment;
    }

    /** Refunds everything that is left, or the given amount in paise. */
    public function refund(Payment $payment, ?int $paise = null): Payment
    {
        // The lock stops a double click on "Refund" from refunding twice.
        return Cache::lock("razorpay-refund:{$payment->id}", 60)->block(5, function () use ($payment, $paise) {
            $payment->refresh();
            if (! $payment->isPaid()) {
                throw new RazorpayException('Only a paid payment can be refunded.');
            }
            if ($payment->key_id !== $this->keyId()) {
                throw new RazorpayException("This payment was made with other keys ({$payment->key_id}), so the current keys cannot refund it.");
            }

            $left = $payment->amount - $payment->amount_refunded;
            $paise ??= $left;
            if ($paise < 1 || $paise > $left) {
                throw new RazorpayException(sprintf('Cannot refund %s %s: only %s is left to refund.', $payment->currency, number_format($paise / 100, 2), number_format($left / 100, 2)));
            }

            try {
                $this->client->refund($payment->payment_id, $paise);
            } catch (RazorpayException $e) {
                // Razorpay's own text for this says nothing useful.
                if (strcasecmp($e->getMessage(), 'invalid request sent') === 0) {
                    throw new RazorpayException('Razorpay refused the refund. A common reason is a balance lower than the refund: fees are taken out of each payment. Check your balance in the Dashboard.', $e->errorCode, $e->httpStatus, $e);
                }

                throw $e;
            }

            return $this->change($payment, fn (Payment $row) => $this->applyRefund($row, $row->amount_refunded + $paise));
        });
    }

    /** 499.99 => 49999. Strings are safest for money: toPaise('499.99'). */
    public function toPaise(int|float|string $rupees): int
    {
        if (! is_numeric($rupees) || $rupees < 0) {
            throw new InvalidArgumentException("Invalid amount: {$rupees}");
        }
        $paise = (int) round((float) $rupees * 100);
        if (abs((float) $rupees * 100 - $paise) > 0.0001) {
            throw new InvalidArgumentException("{$rupees} has more than two decimal places.");
        }

        return $paise;
    }

    /** The simulator never runs in production, whatever the config says. */
    public function simulating(): bool
    {
        return config('razorpay.simulate') && app()->environment('local', 'testing');
    }

    public function keyId(): string
    {
        return $this->simulating() ? Simulator::KEY_ID : (string) config('razorpay.key_id');
    }

    public function keySecret(): ?string
    {
        return $this->simulating() ? Simulator::secret() : config('razorpay.key_secret');
    }

    /** @param array<string, mixed> $attempt */
    protected function capture(Payment $payment, array $attempt): array
    {
        try {
            return $this->client->capture($attempt['id'], $attempt['amount'], $attempt['currency']);
        } catch (RazorpayException $e) {
            // Another request may have captured it a moment ago.
            $captured = collect($this->client->orderPayments($payment->order_id))->firstWhere('captured', true);

            return $captured ?? throw $e;
        }
    }

    /** @param array<string, mixed> $attempt A Razorpay payment entity */
    protected function apply(Payment $payment, array $attempt): Payment
    {
        return $this->change($payment, function (Payment $row) use ($attempt) {
            if ($attempt['captured'] ?? false) {
                if (! $row->isPaid()) {
                    $row->fill([
                        'status' => PaymentStatus::Paid,
                        'payment_id' => $attempt['id'],
                        'method' => $attempt['method'] ?? null,
                        'paid_at' => now(),
                        'error_code' => null,
                        'error_description' => null,
                    ])->save();
                    PaymentPaid::dispatch($row);
                }
                $this->applyRefund($row, (int) ($attempt['amount_refunded'] ?? 0));
            } elseif ($row->isPaid()) {
                return; // Old news about an earlier attempt.
            } elseif ($attempt['status'] === 'authorized') {
                $row->update(['status' => PaymentStatus::Authorized, 'payment_id' => $attempt['id'], 'error_code' => null, 'error_description' => null]);
            } elseif ($attempt['status'] === 'created') {
                $row->update([
                    'status' => PaymentStatus::Pending,
                    'payment_id' => $attempt['id'],
                    'error_code' => null,
                    'error_description' => null,
                ]);
            } elseif ($attempt['status'] === 'failed' && ($row->status !== PaymentStatus::Failed || $row->payment_id !== $attempt['id'])) {
                $row->update([
                    'status' => PaymentStatus::Failed,
                    'payment_id' => $attempt['id'],
                    'error_code' => $attempt['error_code'] ?? null,
                    'error_description' => $attempt['error_description'] ?? null,
                ]);
                PaymentFailed::dispatch($row);
            }
        });
    }

    protected function applyRefund(Payment $row, int $refunded): void
    {
        // Refunds only grow. A slow response must not undo a newer one.
        if ($refunded <= $row->amount_refunded) {
            return;
        }
        $row->update([
            'amount_refunded' => $refunded,
            'status' => $refunded >= $row->amount ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded,
        ]);
        PaymentRefunded::dispatch($row);
    }

    /**
     * Changes the row under a lock. Events fire inside the transaction on purpose:
     * if a listener throws, the status is rolled back and the next webhook retry
     * runs the listener again instead of losing the order.
     */
    protected function change(Payment $payment, callable $callback): Payment
    {
        DB::connection($payment->getConnectionName())->transaction(
            fn () => $callback(Payment::query()->lockForUpdate()->findOrFail($payment->getKey())),
        );

        return $payment->refresh();
    }
}
