<?php

namespace Wysio\Laravel;

use Illuminate\Support\ServiceProvider;

class WysioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Wysio::class);
        $this->app->alias(Wysio::class, 'wysio');

        $this->app->singleton(Assets::class, fn () => Assets::bundled());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            // Also under `laravel-assets`: the default Laravel app republishes that tag
            // on `composer update`, so published files follow package updates.
            $this->publishes([
                Assets::bundled()->distPath() => public_path('vendor/wysio'),
            ], ['wysio-assets', 'laravel-assets']);
        }
    }
}
