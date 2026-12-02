<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Collection;
use App\Models\CollectionProduct;
use App\Models\Product;
use App\Models\ProductColor;
use App\Models\ProductImage;
use App\Models\ProductionPartner;
use App\Models\ProductSize;
use App\Models\ProductSpecification;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\StoreSetting;
use App\Models\TeamMember;
use App\Observers\ProductObserver;
use App\Observers\StorefrontCacheObserver;
use App\Services\CurrencyConverter;
use Filament\Pages\BasePage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        Model::shouldBeStrict(! app()->isProduction());

        // migrate:fresh/refresh/reset/rollback and db:wipe refuse to run in production.
        DB::prohibitDestructiveCommands(app()->isProduction());

        // Log any single query slower than DB_SLOW_QUERY_MS (0 disables).
        $slowMs = (int) config('database.slow_query_ms');

        if ($slowMs > 0) {
            DB::listen(function (QueryExecuted $query) use ($slowMs): void {
                if ($query->time >= $slowMs) {
                    Log::warning('Slow query', ['ms' => $query->time, 'sql' => $query->sql, 'connection' => $query->connectionName]);
                }
            });
        }

        // Manual stock edits in the admin are logged as stock movements.
        Product::observe(ProductObserver::class);

        // Every model that feeds a cached public endpoint (CatalogCache) bumps
        // the catalog version when it changes. Writes that bypass model events
        // bump explicitly: StockService::adjustMany and Filament reordering.
        foreach ([
            Product::class,
            ProductImage::class,
            ProductColor::class,
            ProductSize::class,
            ProductSpecification::class,
            Category::class,
            Collection::class,
            CollectionProduct::class,
            Review::class,
            StoreSetting::class,
            TeamMember::class,
            ProductionPartner::class,
            ShippingZone::class,
            ShippingMethod::class,
        ] as $model) {
            $model::observe(StorefrontCacheObserver::class);
        }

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

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower(trim((string) $request->input('email'))).'|'.$request->ip()));

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('email-code', fn (Request $request) => Limit::perMinute(3)
            ->by((string) ($request->user('customer')?->getKey() ?? $request->ip())));

        RateLimiter::for('cart', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        RateLimiter::for('wishlist', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        RateLimiter::for('payments', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        RateLimiter::for('review-submit', fn (Request $request) => Limit::perHour(5)
            ->by((string) ($request->user('customer')?->getKey() ?? $request->ip())));

        // Gateways retry webhooks and share IPs; never drop a legitimate retry.
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(1000)->by($request->ip()));
    }
}
