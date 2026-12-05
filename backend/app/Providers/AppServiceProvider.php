<?php

namespace App\Providers;

use App\Metrics\FileStorage;
use Illuminate\Support\ServiceProvider;
use Prometheus\CollectorRegistry;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CollectorRegistry::class, function (): CollectorRegistry {
            $storagePath = storage_path('framework/cache/prometheus_metrics.json');

            return new CollectorRegistry(new FileStorage($storagePath));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
