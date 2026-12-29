<?php

namespace RazorpayKit\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use RazorpayKit\Events\WebhookReceived;
use RazorpayKit\Models\Payment;
use RazorpayKit\Models\WebhookEvent;
use RazorpayKit\Razorpay;

class ProcessWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $webhookEventId) {}

    public function handle(Razorpay $razorpay): void
    {
        // The lock keeps two copies of the same event from running side by side.
        Cache::lock("razorpay-webhook:{$this->webhookEventId}", 120)->block(10, function () use ($razorpay) {
            $row = WebhookEvent::findOrFail($this->webhookEventId);
            if ($row->processed_at) {
                return;
            }

            // Orders made outside this package are left to WebhookReceived listeners.
            $orderId = data_get($row->payload, 'payload.payment.entity.order_id')
                ?? data_get($row->payload, 'payload.order.entity.id');
            $payment = $orderId ? Payment::firstWhere('order_id', $orderId) : null;
            if ($payment) {
                $razorpay->sync($payment);
            }

            WebhookReceived::dispatch($row->event, $row->payload);
            $row->update(['processed_at' => now()]);
        });
    }
}
