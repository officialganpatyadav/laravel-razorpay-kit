<?php

namespace RazorpayKit\Tests;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Events\PaymentFailed;
use RazorpayKit\Events\PaymentPaid;
use RazorpayKit\Events\PaymentRefunded;
use RazorpayKit\Exceptions\RazorpayException;
use RazorpayKit\Facades\Razorpay;
use RazorpayKit\Models\Payment;

class PaymentTest extends TestCase
{
    private function returnFromCheckout(Payment $payment, array $data = [])
    {
        return $this->post("/razorpay/callback/{$payment->id}", $data + [
            'razorpay_payment_id' => 'pay_1',
            'razorpay_signature' => hash_hmac('sha256', "{$payment->order_id}|pay_1", 'key-secret'),
        ]);
    }

    public function test_reloading_the_page_reuses_the_unpaid_order(): void
    {
        $booking = Booking::create();
        $first = $booking->payWithRazorpay(49900);
        $this->assertTrue($first->is($booking->payWithRazorpay(49900, 'New text')));
        $this->assertSame('New text', $first->refresh()->description);
        $this->assertFalse($first->is($booking->payWithRazorpay(59900)));

        config(['razorpay.key_id' => 'rzp_live_key']);
        $this->assertFalse($first->is($booking->payWithRazorpay(49900)), 'a test order must not be reused in live mode');
        $this->assertSame(3, $this->orders);
    }

    public function test_a_verified_callback_marks_it_paid_once(): void
    {
        Event::fake([PaymentPaid::class]);
        $booking = Booking::create();
        $payment = $booking->payWithRazorpay(49900, successUrl: '/thanks?a=1');
        $this->attempts = [$this->attempt('captured')];

        $this->returnFromCheckout($payment)->assertStatus(303)->assertRedirect("/thanks?a=1&payment={$payment->id}");
        $this->returnFromCheckout($payment)->assertRedirect();
        $this->webhook('payment.captured', $payment->order_id)->assertOk();

        $this->assertTrue($booking->hasPaidWithRazorpay());
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
    }

    public function test_a_forged_callback_is_not_paid(): void
    {
        Event::fake([PaymentPaid::class]);
        $payment = Razorpay::charge(49900, successUrl: '/thanks', failureUrl: '/retry');
        foreach ([['razorpay_signature' => 'x'], ['razorpay_signature' => ['x']], ['razorpay_payment_id' => ['x']], ['razorpay_payment_id' => 'pay_2']] as $bad) {
            $this->returnFromCheckout($payment, $bad)->assertRedirect("/retry?payment={$payment->id}");
        }
        $this->post("/razorpay/callback/{$payment->id}")->assertRedirect("/retry?payment={$payment->id}");
        $this->assertSame(PaymentStatus::Created, $payment->refresh()->status);
        Event::assertNotDispatched(PaymentPaid::class);
    }

    public function test_a_failed_attempt_then_a_successful_one(): void
    {
        Event::fake([PaymentPaid::class, PaymentFailed::class]);
        $payment = Razorpay::charge(49900, failureUrl: '/retry');
        $this->attempts = [$this->attempt('failed', ['error_description' => 'Declined'])];
        $this->post("/razorpay/callback/{$payment->id}", ['failed' => 1])->assertRedirect("/retry?payment={$payment->id}");
        $payment->sync();
        $this->assertSame([PaymentStatus::Failed, 'Declined'], [$payment->status, $payment->error_description]);
        Event::assertDispatchedTimes(PaymentFailed::class, 1);

        array_unshift($this->attempts, $this->attempt('captured', ['id' => 'pay_2', 'created_at' => 2]));
        $payment->sync();
        $this->assertSame([PaymentStatus::Paid, 'pay_2', null], [$payment->status, $payment->payment_id, $payment->error_description]);
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
    }

    public function test_the_reason_is_kept_when_razorpay_has_not_marked_the_attempt_failed_yet(): void
    {
        Event::fake([PaymentFailed::class]);
        $payment = Razorpay::charge(49900, failureUrl: '/retry');
        $this->attempts = [$this->attempt('created')];
        $error = ['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Popup was closed.']];

        $this->post("/razorpay/callback/{$payment->id}", $error)->assertRedirect("/retry?payment={$payment->id}");
        $this->assertSame([PaymentStatus::Failed, 'Popup was closed.'], [$payment->refresh()->status, $payment->error_description]);
        Event::assertNotDispatched(PaymentFailed::class);

        $this->attempts = [$this->attempt('failed', ['error_description' => 'Declined'])];
        $payment->sync();
        $this->assertSame('Declined', $payment->error_description);
        Event::assertDispatchedTimes(PaymentFailed::class, 1);
        $this->post("/razorpay/callback/{$payment->id}", $error);
        $this->assertSame('Declined', $payment->refresh()->error_description, 'the browser must not overwrite what Razorpay confirmed');

        $this->post("/razorpay/callback/{$payment->id}", ['error' => ['description' => ['x'], 'code' => ['x']]])->assertRedirect();

        $this->attempts = [$this->attempt('captured')];
        $payment->sync();
        $this->post("/razorpay/callback/{$payment->id}", $error)->assertRedirect();
        $this->assertSame([PaymentStatus::Paid, null], [$payment->refresh()->status, $payment->error_description]);
    }

    public function test_authorized_payments_are_captured(): void
    {
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('authorized')];
        $this->assertSame(PaymentStatus::Paid, $payment->sync()->status);
    }

    public function test_capture_can_be_turned_off(): void
    {
        config(['razorpay.capture' => false]);
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('authorized')];
        $this->assertSame(PaymentStatus::Authorized, $payment->sync()->status);
    }

    public function test_an_invoice_is_made_before_the_payment_and_its_link_is_available_after(): void
    {
        $payment = Booking::create()->payWithRazorpay(49900, 'Workshop', ['name' => 'Asha', 'email' => 'a@example.com'], invoice: true);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/invoices')
            && $r['line_items'][0]['amount'] === 49900
            && $r['customer'] === ['name' => 'Asha', 'email' => 'a@example.com']
            && $r['email_notify'] === false && $r['sms_notify'] === false);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/orders'));

        $this->attempts = [$this->attempt('captured', ['invoice_id' => 'inv_1'])];
        $this->assertSame('https://rzp.io/i/test', $payment->sync()->invoiceUrl());

        $this->attempts = [$this->attempt('captured')];
        $this->assertNull($payment->invoiceUrl());
    }

    public function test_the_invoice_signature_is_accepted_only_for_its_own_payment(): void
    {
        $sign = fn (string $receipt, string $status) => [
            'razorpay_payment_id' => 'pay_1',
            'razorpay_invoice_id' => 'inv_1',
            'razorpay_invoice_receipt' => $receipt,
            'razorpay_invoice_status' => $status,
            'razorpay_signature' => hash_hmac('sha256', "inv_1|{$receipt}|{$status}|pay_1", 'key-secret'),
        ];
        [$mine, $other] = [Razorpay::charge(49900, invoice: true), Razorpay::charge(49900, invoice: true)];
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/invoices') && $r['receipt'] === $mine->id);

        // Razorpay has no payment to show yet, so only the signature can move the status.
        foreach ([$sign($other->id, 'paid'), $sign($mine->id, 'issued')] as $bad) {
            $this->post("/razorpay/callback/{$mine->id}", $bad);
            $this->assertSame(PaymentStatus::Created, $mine->refresh()->status);
        }
        $this->post("/razorpay/callback/{$mine->id}", $sign($mine->id, 'paid'));
        $this->assertSame(PaymentStatus::Authorized, $mine->refresh()->status);
    }

    public function test_refunds(): void
    {
        Event::fake([PaymentRefunded::class]);
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('captured')];
        $payment->sync()->refund(9900);
        $this->assertSame([PaymentStatus::PartiallyRefunded, 9900], [$payment->status, $payment->amount_refunded]);

        // The webhook reports the same refund: it must not be counted twice.
        $this->attempts = [$this->attempt('captured', ['amount_refunded' => 9900])];
        $this->webhook('refund.processed', $payment->order_id);
        $this->assertSame(9900, $payment->refresh()->amount_refunded);
        Event::assertDispatchedTimes(PaymentRefunded::class, 1);

        $this->assertSame(PaymentStatus::Refunded, $payment->refund()->status);
        $this->expectException(RazorpayException::class);
        $payment->refund(1);
    }

    public function test_a_payment_made_with_other_keys_is_not_refunded(): void
    {
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('captured')];
        $payment->sync();
        config(['razorpay.key_id' => 'rzp_live_key']);
        $this->expectExceptionMessage('made with other keys (rzp_test_key)');
        $payment->refund();
    }

    public function test_an_unpaid_payment_cannot_be_refunded(): void
    {
        $this->expectExceptionMessage('Only a paid payment');
        Razorpay::charge(49900)->refund();
    }

    public function test_reconcile_finds_a_payment_nobody_told_us_about(): void
    {
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('captured')];
        $this->artisan('razorpay:reconcile')->expectsOutputToContain('found 1 paid')->assertOk();
        $this->assertTrue($payment->refresh()->isPaid());
    }

    #[DataProvider('amounts')]
    public function test_to_paise(int|float|string $rupees, int $paise): void
    {
        $this->assertSame($paise, Razorpay::toPaise($rupees));
    }

    public static function amounts(): array
    {
        return [[499, 49900], [1.15, 115], ['19.99', 1999], [1234567.89, 123456789], [0.29, 29]];
    }

    public function test_bad_amounts(): void
    {
        foreach ([fn () => Razorpay::toPaise(1.005), fn () => Razorpay::toPaise('abc'), fn () => Razorpay::charge(99)] as $call) {
            try {
                $call();
                $this->fail('Expected an exception');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_formatted_amount_uses_indian_grouping(): void
    {
        foreach ([100 => '₹1.00', 49905 => '₹499.05', 123456700 => '₹12,34,567.00', 10000000 => '₹1,00,000.00'] as $paise => $text) {
            $this->assertSame($text, (new Payment(['amount' => $paise, 'currency' => 'INR']))->formattedAmount());
        }
    }

    public function test_missing_keys_give_a_helpful_error(): void
    {
        config(['razorpay.key_secret' => null]);
        $this->expectExceptionMessage('RAZORPAY_KEY_SECRET');
        Razorpay::charge(49900);
    }
}
