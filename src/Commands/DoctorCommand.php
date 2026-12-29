<?php

namespace RazorpayKit\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use RazorpayKit\Client;
use RazorpayKit\Exceptions\RazorpayException;
use RazorpayKit\Razorpay;
use RazorpayKit\Tax;

class DoctorCommand extends Command
{
    protected $signature = 'razorpay:doctor';

    protected $description = 'Check the Razorpay setup and explain what to fix';

    private bool $failed = false;

    public function handle(Razorpay $razorpay, Client $client): int
    {
        $this->failed = false;
        $production = $this->laravel->isProduction();

        if (config('razorpay.simulate')) {
            $razorpay->simulating()
                ? $this->warnAbout('Simulator is ON', 'No real Razorpay calls are made. Set RAZORPAY_SIMULATE=false to use your keys.')
                : $this->warnAbout('RAZORPAY_SIMULATE is ignored here', 'It only works when APP_ENV is local or testing. Set it to false.');
        }

        $key = (string) config('razorpay.key_id');
        if (! $razorpay->simulating()) {
            $keysSet = $this->check('API keys are set', $key !== '' && config('razorpay.key_secret'), 'Set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in .env, then run php artisan config:clear.');
            if ($keysSet) {
                $this->check('Key id looks right', (bool) preg_match('/^rzp_(test|live)_/', $key), 'It should start with rzp_test_ or rzp_live_. Did you swap the id and the secret?');
                try {
                    $client->ping();
                    $this->check('Razorpay accepts the keys', true);
                } catch (RazorpayException $e) {
                    $this->check('Razorpay accepts the keys', false, $e->getMessage());
                }
                if ($production && str_starts_with($key, 'rzp_test_')) {
                    $this->warnAbout('Test keys in production', 'Customers cannot really pay. Switch to rzp_live_ keys.');
                }
                if (! $production && str_starts_with($key, 'rzp_live_')) {
                    $this->warnAbout('Live keys outside production', 'Payments here charge real money.');
                }
            }
        }

        $this->check('Database tables exist', Schema::hasTable('razorpay_payments') && Schema::hasTable('razorpay_webhook_events'), 'Run php artisan migrate.');

        if ((string) config('razorpay.tax.rate') !== '') {
            $this->check('GST rate is a number from 0 to 100', is_numeric(config('razorpay.tax.rate')) && config('razorpay.tax.rate') >= 0 && config('razorpay.tax.rate') <= 100, 'Set RAZORPAY_GST_RATE to 18 for 18%.');
            $this->check('GSTIN looks right', Tax::validGstin((string) config('razorpay.tax.gstin')), 'Set RAZORPAY_GSTIN to your 15-character number, in capitals.');
            $this->check('Payments table can store GST', Schema::hasColumn('razorpay_payments', 'tax'), 'Run php artisan migrate.');
        }

        $secret = config('razorpay.webhook_secret');
        if (! $secret) {
            $production
                ? $this->check('Webhook secret is set', false, 'Set RAZORPAY_WEBHOOK_SECRET. Without webhooks you miss payments when the customer closes the tab.')
                : $this->warnAbout('Webhook secret is not set', 'Fine on your own machine. You need it on the live site.');
        } else {
            $this->check('Webhook secret is set', $secret !== config('razorpay.key_secret'), 'It is the same as the key secret. Use the separate secret you typed when adding the webhook.');
        }

        $url = route('razorpay.webhook');
        if ($production) {
            $this->check('APP_URL uses https', str_starts_with($url, 'https://'), 'Set APP_URL to your https address.');
        }
        $connection = config('razorpay.queue.connection') ?? config('queue.default');
        if ($connection === 'sync' && $production) {
            $this->warnAbout('Queue is "sync"', 'Razorpay waits only 5 seconds for a webhook. Use a real queue and run a worker.');
        } elseif ($connection !== 'sync') {
            $this->line("  <fg=gray>Queue \"{$connection}\": webhooks need a running worker (php artisan queue:work).</>");
        }

        $this->newLine();
        $this->line("  Webhook URL for the Razorpay Dashboard: <options=bold>{$url}</>");
        if (! str_starts_with($url, 'https://')) {
            $this->line('  <fg=gray>Razorpay cannot reach this address. Use your live site or a tunnel.</>');
        }
        $this->line('  Events to select: payment.captured, payment.authorized, payment.failed, order.paid, refund.processed');
        $this->newLine();
        $this->failed ? $this->components->error('Fix the items marked FAIL.') : $this->components->info('Ready.');

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    private function check(string $label, bool $ok, string $fix = ''): bool
    {
        $this->components->twoColumnDetail($label, $ok ? '<fg=green;options=bold>OK</>' : '<fg=red;options=bold>FAIL</>');
        if (! $ok) {
            $this->failed = true;
            $this->line("  <fg=red>{$fix}</>");
        }

        return $ok;
    }

    private function warnAbout(string $label, string $detail): void
    {
        $this->components->twoColumnDetail($label, '<fg=yellow;options=bold>WARN</>');
        $this->line("  <fg=yellow>{$detail}</>");
    }
}
