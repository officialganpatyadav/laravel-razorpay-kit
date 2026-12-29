<?php

namespace RazorpayKit\Tests;

use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Facades\Razorpay;

class SimulatorTest extends TestCase
{
    public function test_the_whole_flow_without_keys(): void
    {
        config(['razorpay.simulate' => true, 'razorpay.key_id' => null, 'razorpay.key_secret' => null]);
        $payment = Razorpay::charge(49900, successUrl: '/ok', failureUrl: '/no');

        $this->postJson('/razorpay/simulator', ['order_id' => $payment->order_id, 'result' => 'failed'])->assertJsonPath('error.code', 'BAD_REQUEST_ERROR');
        $this->post("/razorpay/callback/{$payment->id}", ['failed' => 1])->assertRedirect("/no?payment={$payment->id}");
        $this->assertSame(PaymentStatus::Failed, $payment->refresh()->status);

        $response = $this->postJson('/razorpay/simulator', ['order_id' => $payment->order_id, 'result' => 'success'])->json();
        $this->post("/razorpay/callback/{$payment->id}", $response)->assertRedirect("/ok?payment={$payment->id}");
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertSame(PaymentStatus::Refunded, $payment->refund()->status);
        $this->artisan('razorpay:doctor')->expectsOutputToContain('Simulator is ON')->assertOk();
    }

    public function test_a_pending_payment_settles_by_itself(): void
    {
        config(['razorpay.simulate' => true]);
        $payment = Razorpay::charge(49900, successUrl: '/ok');
        $this->getJson("/razorpay/status/{$payment->id}")->assertExactJson(['status' => 'created', 'url' => null]);

        $this->postJson('/razorpay/simulator', ['order_id' => $payment->order_id, 'result' => 'pending'])->assertExactJson(['pending' => true]);
        $this->getJson("/razorpay/status/{$payment->id}")->assertExactJson(['status' => 'pending', 'url' => "/ok?payment={$payment->id}"]);

        $this->travel(11)->seconds();
        $this->getJson("/razorpay/status/{$payment->id}")->assertJsonPath('status', 'paid');
    }

    public function test_it_is_off_in_production(): void
    {
        config(['razorpay.simulate' => true]);
        $payment = Razorpay::charge(49900);
        $this->app['env'] = 'production';
        $this->assertFalse(Razorpay::simulating());
        $this->postJson('/razorpay/simulator', ['order_id' => $payment->order_id, 'result' => 'success'])->assertNotFound();
        $this->get('/razorpay/simulator.js')->assertNotFound();
        $this->get('/razorpay/button.js')->assertOk();
    }
}
