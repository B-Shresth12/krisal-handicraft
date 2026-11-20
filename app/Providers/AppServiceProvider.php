<?php

namespace App\Providers;

use App\Services\CurrencyConverter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // A singleton so the configured rate is memoized once per request.
        $this->app->singleton(CurrencyConverter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Surface missing eager loads during development and testing instead
        // of silently issuing N+1 queries in the admin.
        Model::preventLazyLoading(! app()->isProduction());
    }
}
