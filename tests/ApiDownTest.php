<?php

namespace RazorpayKit\Tests;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Exceptions\RazorpayException;
use RazorpayKit\Facades\Razorpay;

class ApiDownTest extends TestCase
{
    private function razorpayAnswers(int $status, array $body): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response($body, $status)]);
    }

    public function test_a_verified_payment_is_kept_when_the_api_is_down(): void
    {
        $payment = Razorpay::charge(49900, successUrl: '/thanks');
        $this->razorpayAnswers(500, []);
        $this->post("/razorpay/callback/{$payment->id}", [
            'razorpay_payment_id' => 'pay_1',
            'razorpay_signature' => hash_hmac('sha256', "{$payment->order_id}|pay_1", 'key-secret'),
        ])->assertRedirect("/thanks?payment={$payment->id}");
        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status);

        $this->razorpayAnswers(200, ['items' => [$this->attempt('captured')]]);
        $this->artisan('razorpay:reconcile')->assertOk();
        $this->assertTrue($payment->refresh()->isPaid());
    }

    public function test_a_refused_refund_is_explained_and_changes_nothing(): void
    {
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('captured')];
        $payment->sync();
        $this->razorpayAnswers(400, ['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'invalid request sent']]);
        try {
            $payment->refund();
            $this->fail('Expected an exception');
        } catch (RazorpayException $e) {
            $this->assertStringContainsString('balance', $e->getMessage());
        }
        $this->assertSame([PaymentStatus::Paid, 0], [$payment->refresh()->status, $payment->amount_refunded]);
    }

    public function test_wrong_keys_are_explained(): void
    {
        $this->razorpayAnswers(401, ['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Authentication failed']]);
        $this->artisan('razorpay:doctor')->expectsOutputToContain('Authentication failed')->assertFailed();
        $this->expectException(RazorpayException::class);
        $this->expectExceptionMessage('same pair');
        Razorpay::charge(49900);
    }
}
