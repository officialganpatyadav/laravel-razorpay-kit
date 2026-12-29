<?php

namespace RazorpayKit;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use RazorpayKit\View\Button;

class RazorpayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/razorpay.php', 'razorpay');

        // Not singletons, so config changes in tests and Octane take effect.
        $this->app->bind(Client::class, function ($app) {
            $simulate = config('razorpay.simulate') && $app->environment('local', 'testing');

            return $simulate ? new Simulator($app->make(Factory::class)) : new Client($app->make(Factory::class));
        });
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/razorpay.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'razorpay');
        Blade::component('razorpay-button', Button::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Commands\InstallCommand::class, Commands\DoctorCommand::class, Commands\ReconcileCommand::class, Commands\WebhookTestCommand::class]);
            $this->publishes([__DIR__.'/../config/razorpay.php' => config_path('razorpay.php')], 'razorpay-config');
            $this->publishesMigrations([__DIR__.'/../database/migrations' => database_path('migrations')], 'razorpay-migrations');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/razorpay')], 'razorpay-views');
        }
    }
}
