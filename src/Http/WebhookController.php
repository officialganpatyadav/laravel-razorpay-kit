<?php

namespace RazorpayKit\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RazorpayKit\Jobs\ProcessWebhook;
use RazorpayKit\Models\WebhookEvent;
use RazorpayKit\Signature;

class WebhookController
{
    /** Razorpay waits 5 seconds, so this only checks, stores and queues. */
    public function __invoke(Request $request): Response
    {
        $secret = config('razorpay.webhook_secret');
        if (! $secret) {
            report('A Razorpay webhook arrived but RAZORPAY_WEBHOOK_SECRET is not set.');

            return response('Webhook secret is not configured', 500);
        }

        // Always the raw body: re-encoding JSON changes the bytes and breaks the signature.
        $body = $request->getContent();
        if (! Signature::valid($body, $request->header('X-Razorpay-Signature'), $secret)) {
            return response('Invalid signature', 400);
        }

        $payload = json_decode($body, true);
        if (! is_array($payload) || ! is_string($payload['event'] ?? null)) {
            return response('Unexpected payload', 400);
        }

        $event = WebhookEvent::query()->createOrFirst(
            ['event_id' => $request->header('X-Razorpay-Event-Id') ?: hash('sha256', $body)],
            ['event' => $payload['event'], 'payload' => $payload],
        );

        if (! $event->processed_at) {
            ProcessWebhook::dispatch($event->id)
                ->onConnection(config('razorpay.queue.connection'))
                ->onQueue(config('razorpay.queue.name'));
        }

        return response('OK');
    }
}
