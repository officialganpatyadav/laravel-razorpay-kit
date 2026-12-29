<?php

namespace RazorpayKit\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as Testbench;
use RazorpayKit\HasRazorpayPayments;
use RazorpayKit\RazorpayServiceProvider;

abstract class TestCase extends Testbench
{
    use RefreshDatabase;

    /** What the fake Razorpay API answers for GET orders/{id}/payments. */
    protected array $attempts = [];

    /** What it answers for GET payments/{id}/refunds. */
    protected array $refunds = [];

    protected int $orders = 0;

    protected function getPackageProviders($app): array
    {
        return [RazorpayServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'database.default' => 'testing',
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'razorpay.key_id' => 'rzp_test_key',
            'razorpay.key_secret' => 'key-secret',
            'razorpay.webhook_secret' => 'hook-secret',
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        Schema::create('bookings', fn ($table) => $table->id());
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $path = str($request->url())->after('/v1/')->before('?')->toString();

            return match (true) {
                $path === 'orders' => Http::response(['id' => 'order_'.++$this->orders] + $request->data()),
                $path === 'invoices' => Http::response(['id' => 'inv_1', 'order_id' => 'order_'.++$this->orders]),
                $path === 'invoices/inv_1' => Http::response(['id' => 'inv_1', 'short_url' => 'https://rzp.io/i/test']),
                str_ends_with($path, '/payments') => Http::response(['items' => $this->attempts]),
                str_ends_with($path, '/capture') => Http::response($this->attempts[0] = ['status' => 'captured', 'captured' => true] + $this->attempts[0]),
                str_ends_with($path, '/refunds') => Http::response(['items' => $this->refunds]),
                str_ends_with($path, '/refund') => Http::response(['id' => 'rfnd_1']),
            };
        });
    }

    protected function attempt(string $status, array $extra = []): array
    {
        return $extra + ['id' => 'pay_1', 'status' => $status, 'captured' => $status === 'captured', 'amount' => 49900, 'currency' => 'INR', 'method' => 'upi', 'amount_refunded' => 0, 'created_at' => 1, 'error_code' => null, 'error_description' => null];
    }

    protected function webhook(string $event, string $orderId, string $eventId = 'evt_1', ?string $signature = null): TestResponse
    {
        // Spacing and unicode a JSON round trip would change.
        $body = '{ "event":"'.$event.'", "note":"नमस्ते/x", "payload":{"payment":{"entity":{"order_id":"'.$orderId.'"}}} }';

        return $this->call('POST', '/razorpay/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature ?? hash_hmac('sha256', $body, 'hook-secret'),
            'HTTP_X_RAZORPAY_EVENT_ID' => $eventId,
        ], content: $body);
    }
}

class Booking extends Model
{
    use HasRazorpayPayments;

    public $timestamps = false;
}
