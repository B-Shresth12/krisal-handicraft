<?php

namespace App\Providers;

use App\Models\Product;
use App\Observers\ProductObserver;
use App\Services\CurrencyConverter;
use Filament\Pages\BasePage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

        $this->registerApiRateLimiters();
    }

    /**
     * Named limiters used by the public storefront API. The broad "api"
     * limiter is attached to every route by the api middleware group; the
     * narrower limiters protect the expensive or abuse-prone endpoints.
     */
    private function registerApiRateLimiters(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('newsletter', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('order-lookup', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
    }
}
