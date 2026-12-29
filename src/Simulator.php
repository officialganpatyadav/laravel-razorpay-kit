<?php

namespace RazorpayKit;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RazorpayKit\Exceptions\RazorpayException;

/** Stands in for the Razorpay API on your own machine. State lives in the cache. */
class Simulator extends Client
{
    public const KEY_ID = 'rzp_test_simulator';

    public static function secret(): string
    {
        return hash('sha256', 'razorpay-simulator|'.config('app.key'));
    }

    public function createOrder(array $data): array
    {
        $order = ['id' => 'order_sim'.Str::random(11), 'status' => 'created', 'created_at' => time()] + $data;
        $this->put($order['id'], ['order' => $order, 'payments' => []]);

        return $order;
    }

    public function createInvoice(array $data): array
    {
        $invoiceId = 'inv_sim'.Str::random(11);
        $order = $this->createOrder(['amount' => $data['line_items'][0]['amount'], 'currency' => $data['currency'], 'invoice_id' => $invoiceId]);

        return ['id' => $invoiceId, 'order_id' => $order['id']];
    }

    public function invoice(string $invoiceId): array
    {
        return ['id' => $invoiceId, 'short_url' => url('/')."#simulated-invoice-{$invoiceId}"];
    }

    /** A pending payment succeeds by itself after this many seconds. */
    public const PENDING_SECONDS = 10;

    public function orderPayments(string $orderId): array
    {
        $state = $this->get($orderId);
        foreach ($state['payments'] as $i => $payment) {
            if ($payment['status'] === 'created' && $payment['created_at'] <= now()->timestamp - self::PENDING_SECONDS) {
                $state['payments'][$i] = ['status' => 'captured', 'captured' => true] + $payment;
                $this->put($orderId, $state);
            }
        }

        return array_values($state['payments']);
    }

    /** What the customer does in the simulated Checkout window. */
    public function attempt(string $orderId, string $result, string $method = 'upi'): array
    {
        $state = $this->get($orderId);
        $failed = $result === 'failed';
        $payment = [
            'id' => 'pay_sim'.Str::random(11),
            'order_id' => $orderId,
            'invoice_id' => $state['order']['invoice_id'] ?? null,
            'amount' => $state['order']['amount'],
            'currency' => $state['order']['currency'],
            'method' => $method,
            'status' => ['success' => 'captured', 'pending' => 'created'][$result] ?? 'failed',
            'captured' => $result === 'success',
            'amount_refunded' => 0,
            'error_code' => $failed ? 'BAD_REQUEST_ERROR' : null,
            'error_description' => $failed ? 'Payment was declined by the bank (simulated).' : null,
            'created_at' => now()->timestamp,
        ];
        array_unshift($state['payments'], $payment);
        $this->put($orderId, $state);
        Cache::put("razorpay-sim:{$payment['id']}", $orderId, now()->addDays(7));

        return $payment;
    }

    public function capture(string $paymentId, int $amount, string $currency): array
    {
        return $this->update($paymentId, fn (array $p) => ['status' => 'captured', 'captured' => true] + $p);
    }

    public function refund(string $paymentId, int $amount): array
    {
        $refund = ['id' => 'rfnd_sim'.Str::random(11), 'payment_id' => $paymentId, 'amount' => $amount, 'status' => 'processed', 'created_at' => now()->timestamp];
        $this->update($paymentId, fn (array $p) => ['amount_refunded' => $p['amount_refunded'] + $amount, 'refunds' => [$refund, ...$p['refunds'] ?? []]] + $p);

        return $refund;
    }

    public function refunds(string $paymentId): array
    {
        return $this->update($paymentId, fn (array $p) => $p)['refunds'] ?? [];
    }

    public function ping(): void {}

    private function update(string $paymentId, callable $callback): array
    {
        $orderId = Cache::get("razorpay-sim:{$paymentId}") ?? throw new RazorpayException("Unknown simulated payment {$paymentId}.");
        $state = $this->get($orderId);
        foreach ($state['payments'] as $i => $payment) {
            if ($payment['id'] === $paymentId) {
                $state['payments'][$i] = $updated = $callback($payment);
            }
        }
        $this->put($orderId, $state);

        return $updated;
    }

    private function get(string $orderId): array
    {
        return Cache::get("razorpay-sim:{$orderId}") ?? throw new RazorpayException("Unknown simulated order {$orderId}. Was the cache cleared?");
    }

    private function put(string $orderId, array $state): void
    {
        Cache::put("razorpay-sim:{$orderId}", $state, now()->addDays(7));
    }
}
