<?php

namespace RazorpayKit\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Any verified webhook, once per event id. Useful for subscriptions, payment links and so on. */
class WebhookReceived
{
    use Dispatchable;

    /** @param array<string, mixed> $payload */
    public function __construct(public string $event, public array $payload) {}
}
