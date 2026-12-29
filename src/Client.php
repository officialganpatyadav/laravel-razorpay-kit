<?php

namespace RazorpayKit;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use RazorpayKit\Exceptions\RazorpayException;

/** The few Razorpay API calls this package needs, on top of Laravel's HTTP client. */
class Client
{
    public function __construct(protected Factory $http) {}

    /** @return array<string, mixed> */
    public function createOrder(array $data): array
    {
        return $this->send('post', 'orders', $data);
    }

    /**
     * An invoice brings its own order. Paying that order marks the invoice as paid.
     *
     * @return array<string, mixed>
     */
    public function createInvoice(array $data): array
    {
        return $this->send('post', 'invoices', $data);
    }

    /** @return array<string, mixed> */
    public function invoice(string $invoiceId): array
    {
        return $this->send('get', "invoices/{$invoiceId}");
    }

    /** @return list<array<string, mixed>> */
    public function orderPayments(string $orderId): array
    {
        return $this->send('get', "orders/{$orderId}/payments")['items'] ?? [];
    }

    /** @return array<string, mixed> */
    public function capture(string $paymentId, int $amount, string $currency): array
    {
        return $this->send('post', "payments/{$paymentId}/capture", compact('amount', 'currency'));
    }

    /** @return array<string, mixed> */
    public function refund(string $paymentId, int $amount): array
    {
        return $this->send('post', "payments/{$paymentId}/refund", compact('amount'));
    }

    /** @return list<array<string, mixed>> */
    public function refunds(string $paymentId): array
    {
        return $this->send('get', "payments/{$paymentId}/refunds", ['count' => 100])['items'] ?? [];
    }

    /** Checks that the keys work without creating anything. */
    public function ping(): void
    {
        $this->send('get', 'orders', ['count' => 1]);
    }

    /** @return array<string, mixed> */
    protected function send(string $method, string $path, array $data = []): array
    {
        $key = config('razorpay.key_id');
        $secret = config('razorpay.key_secret');

        if (! $key || ! $secret) {
            throw new RazorpayException('Razorpay keys are missing. Set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in .env, then run "php artisan razorpay:doctor".');
        }

        try {
            $response = $this->http->baseUrl(config('razorpay.base_url'))
                ->withBasicAuth($key, $secret)
                ->timeout(config('razorpay.timeout'))
                ->acceptJson()
                ->asJson()
                ->{$method}($path, $data);
        } catch (ConnectionException $e) {
            throw new RazorpayException('Could not reach Razorpay: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed() || ! is_array($response->json())) {
            $message = $response->json('error.description') ?? "Razorpay returned HTTP {$response->status()}";
            if ($response->status() === 401) {
                $message .= '. Check that RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET belong to the same pair.';
            }

            throw new RazorpayException($message, $response->json('error.code'), $response->status());
        }

        return $response->json();
    }
}
