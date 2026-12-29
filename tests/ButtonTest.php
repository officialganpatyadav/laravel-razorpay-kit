<?php

namespace RazorpayKit\Tests;

use Illuminate\Support\Facades\Blade;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Facades\Razorpay;

class ButtonTest extends TestCase
{
    private function settings(string $html): array
    {
        preg_match('/data-razorpay="([^"]*)"/', $html, $match);

        return json_decode(html_entity_decode($match[1]), true);
    }

    public function test_it_renders_the_order_and_never_the_secret(): void
    {
        $payment = Razorpay::charge(49900, description: '"><script>x</script>', prefill: ['email' => 'a@b.c', 'name' => '']);
        $html = Blade::render('<x-razorpay-button :payment="$payment" class="mt-4" /><x-razorpay-button :payment="$payment">Book</x-razorpay-button>', compact('payment'));

        $this->assertStringContainsString('Pay ₹499.00', $html);
        $this->assertStringContainsString('mt-4', $html);
        $this->assertSame(1, substr_count($html, '<script'));
        $this->assertStringNotContainsString('key-secret', $html);

        $settings = $this->settings($html);
        $this->assertSame('https://checkout.razorpay.com/v1/checkout.js', $settings['src']);
        $this->assertSame('order_1', $settings['options']['order_id']);
        $this->assertSame(['email' => 'a@b.c'], $settings['options']['prefill']);
        $this->assertArrayNotHasKey('callback_url', $settings['options']);
    }

    public function test_options_cannot_replace_the_order(): void
    {
        $payment = Razorpay::charge(49900);
        $html = Blade::render('<x-razorpay-button :payment="$payment" redirect :options="[\'order_id\' => \'bad\', \'retry\' => [\'enabled\' => false]]" />', compact('payment'));
        $options = $this->settings($html)['options'];
        $this->assertSame('order_1', $options['order_id']);
        $this->assertFalse($options['retry']['enabled']);
        $this->assertStringEndsWith("/razorpay/callback/{$payment->id}", $options['callback_url']);
    }

    public function test_a_paid_payment_has_no_button(): void
    {
        $payment = Razorpay::charge(49900);
        $payment->update(['status' => PaymentStatus::Paid]);
        $html = Blade::render('<x-razorpay-button :payment="$payment" />', compact('payment'));
        $this->assertStringNotContainsString('<button', $html);
        $this->assertStringContainsString('Paid ₹499.00', $html);
    }
}
