<?php

namespace App\Providers;

use App\Models\Product;
use App\Observers\ProductObserver;
use App\Services\CurrencyConverter;
use Filament\Pages\BasePage;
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

        // Manual stock edits in the admin are logged as stock movements.
        Product::observe(ProductObserver::class);

        // Long resource forms keep their save/cancel actions visible while
        // scrolling. Individual pages may still opt out by redeclaring it.
        BasePage::$formActionsAreSticky = true;
    }
}
