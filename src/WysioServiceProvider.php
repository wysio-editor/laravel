<?php

namespace Wysio\Laravel;

use Illuminate\Support\ServiceProvider;

class WysioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Wysio::class);
        $this->app->alias(Wysio::class, 'wysio');
    }

    public function boot(): void
    {
        //
    }
}
