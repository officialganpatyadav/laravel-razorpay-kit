<?php

namespace RazorpayKit\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RazorpayKit\Models\WebhookEvent;
use RazorpayKit\Signature;

class WebhookTestCommand extends Command
{
    protected $signature = 'razorpay:webhook-test {--url= : Public address of the site, for example your tunnel}';

    protected $description = 'Send a signed test webhook to your own site and check that it is processed';

    public function handle(): int
    {
        $secret = config('razorpay.webhook_secret');
        if (! $secret) {
            return $this->problem('RAZORPAY_WEBHOOK_SECRET is empty. Set it in .env first.');
        }

        $path = route('razorpay.webhook', absolute: false);
        $url = $this->option('url') ? rtrim($this->option('url'), '/').$path : route('razorpay.webhook');
        $id = 'test_'.Str::random(16);
        $body = json_encode(['event' => 'kit.test', 'payload' => []]);
        $this->line("  Sending to {$url}");

        try {
            $response = Http::timeout(10)->withoutRedirecting()->withBody($body, 'application/json')->withHeaders([
                'X-Razorpay-Signature' => Signature::sign($body, $secret),
                'X-Razorpay-Event-Id' => $id,
            ])->post($url);
        } catch (ConnectionException) {
            return $this->problem('Nothing answered. Is the site running (php artisan serve), and is the address right?');
        }

        if ($response->status() !== 200) {
            return $this->problem("The site answered HTTP {$response->status()}: ".Str::limit(strip_tags($response->body()), 150));
        }
        $this->components->twoColumnDetail('Received and signature accepted', '<fg=green;options=bold>OK</>');

        for ($i = 0; $i < 10; $i++) {
            $event = WebhookEvent::firstWhere('event_id', $id);
            if (! $event) {
                return $this->problem('The answer did not come from this app: the event is not in its database.');
            }
            if ($event->processed_at) {
                $event->delete();
                $this->components->twoColumnDetail('Processed', '<fg=green;options=bold>OK</>');
                $this->components->info('Webhooks work.');
                $this->line(str_starts_with($url, 'https://')
                    ? "  Address for the Razorpay Dashboard: {$url}"
                    : '  Razorpay itself needs a public https address. Test yours with --url=https://...');

                return self::SUCCESS;
            }
            usleep(500_000);
        }

        return $this->problem('Received but not processed after 5 seconds. Start a worker: php artisan queue:work');
    }

    private function problem(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}
