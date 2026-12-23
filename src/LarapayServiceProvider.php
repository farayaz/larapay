<?php

namespace Farayaz\Larapay;

use Illuminate\Support\ServiceProvider;

class LarapayServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->singleton(Larapay::class);
        $this->app->alias(Larapay::class, 'larapay');
    }

    /**
     * Bootstrap any package services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([Console\MakeGateway::class]);
        }

        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'larapay');
        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/larapay'),
        ], 'larapay');
    }
}
