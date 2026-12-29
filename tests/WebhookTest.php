<?php

namespace RazorpayKit\Tests;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use RazorpayKit\Enums\PaymentStatus;
use RazorpayKit\Events\PaymentFailed;
use RazorpayKit\Events\PaymentPaid;
use RazorpayKit\Events\WebhookReceived;
use RazorpayKit\Facades\Razorpay;
use RazorpayKit\Jobs\ProcessWebhook;
use RazorpayKit\Models\Payment;
use RazorpayKit\Models\WebhookEvent;
use RuntimeException;

class WebhookTest extends TestCase
{
    public function test_it_marks_the_payment_paid_without_the_browser(): void
    {
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('captured')];
        $this->webhook('order.paid', $payment->order_id)->assertOk();
        $this->assertTrue($payment->refresh()->isPaid());
    }

    public function test_repeats_are_processed_once(): void
    {
        Event::fake([WebhookReceived::class]);
        $this->webhook('payment.captured', 'order_other')->assertOk();
        $this->webhook('payment.captured', 'order_other')->assertOk();
        $this->webhook('payment.captured', 'order_other', 'evt_2')->assertOk();
        Event::assertDispatchedTimes(WebhookReceived::class, 2);
    }

    public function test_a_pending_payment_becomes_paid(): void
    {
        $payment = $this->pending();
        $this->attempts = [$this->attempt('captured')];
        $this->webhook('payment.captured', $payment->order_id)->assertOk();
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
    }

    public function test_a_pending_payment_becomes_failed_and_can_still_be_paid(): void
    {
        Event::fake([PaymentFailed::class, PaymentPaid::class]);
        $payment = $this->pending();
        $this->attempts = [$this->attempt('failed', ['error_description' => 'Declined'])];
        $this->webhook('payment.failed', $payment->order_id)->assertOk();
        $this->assertSame([PaymentStatus::Failed, 'Declined'], [$payment->refresh()->status, $payment->error_description]);
        Event::assertDispatchedTimes(PaymentFailed::class, 1);

        // Some banks report success after a failure.
        $this->attempts = [$this->attempt('captured')];
        $this->webhook('payment.captured', $payment->order_id, 'evt_2')->assertOk();
        $this->assertSame([PaymentStatus::Paid, null], [$payment->refresh()->status, $payment->error_description]);
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
    }

    public function test_events_in_the_wrong_order_do_not_undo_a_payment(): void
    {
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('captured')];
        foreach (['order.paid', 'payment.captured', 'payment.authorized', 'payment.failed'] as $i => $event) {
            $this->webhook($event, $payment->order_id, "evt_{$i}")->assertOk();
            $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        }
    }

    public function test_a_refund_made_in_the_dashboard_is_recorded(): void
    {
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('captured')];
        $payment->sync();
        $this->attempts = [$this->attempt('captured', ['amount_refunded' => 10000])];
        $this->webhook('refund.processed', $payment->order_id)->assertOk();
        $this->assertSame([PaymentStatus::PartiallyRefunded, 10000], [$payment->refresh()->status, $payment->amount_refunded]);
    }

    private function pending(): Payment
    {
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('created')];
        $this->assertSame(PaymentStatus::Pending, $payment->sync()->status);

        return $payment;
    }

    public function test_bad_signatures_are_rejected(): void
    {
        $this->webhook('payment.captured', 'order_1', signature: 'nope')->assertStatus(400);
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_a_missing_secret_never_accepts_anything(): void
    {
        Exceptions::fake();
        config(['razorpay.webhook_secret' => '']);
        $this->webhook('payment.captured', 'order_1', signature: hash_hmac('sha256', '', ''))->assertStatus(500);
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_it_only_stores_and_queues_during_the_request(): void
    {
        Queue::fake();
        config(['razorpay.queue.name' => 'payments']);
        $this->webhook('payment.captured', 'order_1')->assertOk();
        Queue::assertPushedOn('payments', ProcessWebhook::class);
    }

    public function test_a_crashing_listener_runs_again_on_the_retry(): void
    {
        $runs = 0;
        Event::listen(PaymentPaid::class, function () use (&$runs) {
            if (++$runs === 1) {
                throw new RuntimeException('mail server down');
            }
        });
        $payment = Razorpay::charge(49900);
        $this->attempts = [$this->attempt('captured')];

        $this->webhook('payment.captured', $payment->order_id)->assertStatus(500);
        $this->assertFalse($payment->refresh()->isPaid());

        $this->webhook('payment.captured', $payment->order_id)->assertOk();
        $this->assertTrue($payment->refresh()->isPaid());
        $this->assertSame(2, $runs);
    }
}
