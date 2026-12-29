<?php

namespace RazorpayKit\Tests;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RazorpayKit\Models\WebhookEvent;
use RazorpayKit\RazorpayServiceProvider;

class CommandsTest extends TestCase
{
    /** Sends the command's HTTP request into this app instead of over the network. */
    private function loopback(): void
    {
        Http::swap(new Factory);
        Http::fake(function ($request) {
            $response = $this->call('POST', '/razorpay/webhook', server: [
                'HTTP_X_RAZORPAY_SIGNATURE' => $request->header('X-Razorpay-Signature')[0],
                'HTTP_X_RAZORPAY_EVENT_ID' => $request->header('X-Razorpay-Event-Id')[0],
            ], content: $request->body());

            return Http::response($response->getContent(), $response->status());
        });
    }

    public function test_webhook_test_passes_and_cleans_up(): void
    {
        $this->loopback();
        $this->artisan('razorpay:webhook-test', ['--url' => 'https://demo.example/'])
            ->expectsOutputToContain('https://demo.example/razorpay/webhook')->assertOk();
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_webhook_test_explains_failures(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('Not found', 404)]);
        $this->artisan('razorpay:webhook-test')->expectsOutputToContain('HTTP 404')->assertFailed();

        config(['razorpay.webhook_secret' => null]);
        $this->artisan('razorpay:webhook-test')->expectsOutputToContain('RAZORPAY_WEBHOOK_SECRET')->assertFailed();
    }

    public function test_doctor_checks_the_gst_settings_only_when_a_rate_is_set(): void
    {
        config(['razorpay.simulate' => true]);
        $this->artisan('razorpay:doctor')->doesntExpectOutputToContain('GSTIN')->assertOk();

        config(['razorpay.tax.rate' => '18', 'razorpay.tax.gstin' => '27aaaaa']);
        $this->artisan('razorpay:doctor')->expectsOutputToContain('RAZORPAY_GSTIN')->assertFailed();

        config(['razorpay.tax.gstin' => '27AAAAA0000A1Z5']);
        $this->artisan('razorpay:doctor')->assertOk();
    }

    public function test_install_edits_env_and_css_once(): void
    {
        $root = sys_get_temp_dir().'/razorpay-kit-'.uniqid();
        File::makeDirectory("$root/resources/css", recursive: true);
        File::makeDirectory("$root/app");
        File::put("$root/composer.json", '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
        File::put("$root/.env", "APP_NAME=Shop\nRAZORPAY_KEY_ID=keep_me\n");
        File::put("$root/resources/css/app.css", "@import 'tailwindcss';\n\n@theme {}\n");
        $this->app->setBasePath($root);
        (new RazorpayServiceProvider($this->app))->boot(); // Publish into the temporary app.

        try {
            $this->artisan('razorpay:install')->expectsConfirmation('Run the migrations now?', 'no')->assertOk();
            $this->artisan('razorpay:install')->expectsConfirmation('Run the migrations now?', 'no')->assertOk();
            $env = File::get("$root/.env");
            $this->assertStringContainsString('RAZORPAY_KEY_ID=keep_me', $env);
            $this->assertSame(1, substr_count($env, 'RAZORPAY_KEY_ID'));
            $this->assertMatchesRegularExpression('/^RAZORPAY_WEBHOOK_SECRET=\w{40}$/m', $env);
            $this->assertStringContainsString('namespace App\\Listeners;', File::get("$root/app/Listeners/HandlePaymentPaid.php"));
            $this->assertStringContainsString('PaymentRefunded $event', File::get("$root/app/Listeners/HandlePaymentRefunded.php"));
            $css = File::get("$root/resources/css/app.css");
            $this->assertStringStartsWith("@import 'tailwindcss';\n\n@source", $css);
            $this->assertSame(1, substr_count($css, '@source'));
            $this->assertCount(1, File::glob("$root/database/migrations/*_create_razorpay_tables.php"));
        } finally {
            File::deleteDirectory($root);
        }
    }
}
