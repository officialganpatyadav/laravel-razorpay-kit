<?php

namespace RazorpayKit\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class InstallCommand extends Command
{
    protected $signature = 'razorpay:install {--migrate : Run the migrations without asking}';

    protected $description = 'Set everything up: config, migration, .env, Tailwind and a listener';

    public function handle(): int
    {
        $this->callSilently('vendor:publish', ['--tag' => 'razorpay-config']);
        if (! glob(database_path('migrations/*_create_razorpay_tables.php'))) {
            $this->callSilently('vendor:publish', ['--tag' => 'razorpay-migrations']);
        }
        $this->components->info('Published config/razorpay.php and the migration.');

        // The simulator is on only in your own .env, so the first run works without keys.
        $this->addToEnv(base_path('.env'), ['RAZORPAY_KEY_ID' => '', 'RAZORPAY_KEY_SECRET' => '', 'RAZORPAY_WEBHOOK_SECRET' => Str::random(40), 'RAZORPAY_SIMULATE' => 'true']);
        $this->addToEnv(base_path('.env.example'), ['RAZORPAY_KEY_ID' => '', 'RAZORPAY_KEY_SECRET' => '', 'RAZORPAY_WEBHOOK_SECRET' => '', 'RAZORPAY_SIMULATE' => 'false']);

        $this->addToCss(resource_path('css/app.css'));
        $this->addListener('HandlePaymentPaid', 'listener.stub');
        $this->addListener('HandlePaymentRefunded', 'refund-listener.stub');

        if ($this->option('migrate') || $this->confirm('Run the migrations now?', true)) {
            $this->call('migrate');
        }

        $this->line('  Next:');
        $this->line('  1. Put <x-razorpay-button :payment="$payment" /> on a page. The simulator is on, so no keys are needed.');
        $this->line('  2. Confirm the order and send notifications in app/Listeners/HandlePaymentPaid.php');
        $this->line('  3. For real test payments, add your keys to .env, set RAZORPAY_SIMULATE=false and run php artisan razorpay:doctor');

        return self::SUCCESS;
    }

    /** @param array<string, string> $values */
    private function addToEnv(string $path, array $values): void
    {
        if (! is_file($path)) {
            return;
        }
        $env = file_get_contents($path);
        $new = '';
        foreach ($values as $key => $value) {
            if (! preg_match("/^\s*{$key}\s*=/m", $env)) {
                $new .= "{$key}={$value}\n";
            }
        }
        if ($new !== '') {
            file_put_contents($path, rtrim($env)."\n\n".$new);
            $this->components->info('Added Razorpay settings to '.basename($path).'.');
        }
    }

    private function addListener(string $class, string $stub): void
    {
        $path = app_path("Listeners/{$class}.php");
        if (is_file($path)) {
            return;
        }
        (new Filesystem)->ensureDirectoryExists(dirname($path));
        file_put_contents($path, str_replace('{{ namespace }}', $this->laravel->getNamespace(), file_get_contents(__DIR__.'/../../stubs/'.$stub)));
        $this->components->info('Created app/Listeners/'.$class.'.php.');
    }

    /** Tailwind v4 skips vendor folders unless told to look there. */
    private function addToCss(string $path): void
    {
        $css = is_file($path) ? file_get_contents($path) : '';
        if (str_contains($css, 'razorpay-kit') || ! preg_match('/@import\s+[\'"]tailwindcss[\'"][^;]*;/', $css, $import)) {
            return;
        }
        $source = "@source '../../vendor/officialganpatyadav/laravel-razorpay-kit/resources/views';";
        file_put_contents($path, str_replace($import[0], $import[0]."\n\n".$source, $css));
        $this->components->info('Added the button styles to resources/css/app.css. Run npm run build.');
    }
}
