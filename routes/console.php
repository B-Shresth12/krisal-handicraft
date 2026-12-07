<?php

use App\Models\Cart;
use App\Models\Product;
use App\Models\Review;
use App\Support\CatalogCache;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Guest carts idle for more than 30 days are deleted (customer carts are kept).
Artisan::command('carts:prune', function () {
    $deleted = Cart::query()
        ->whereNull('customer_id')
        ->where(fn ($query) => $query
            ->where('last_activity_at', '<', now()->subDays(30))
            ->orWhere(fn ($query) => $query->whereNull('last_activity_at')->where('updated_at', '<', now()->subDays(30))))
        ->delete();

    $this->info("Pruned {$deleted} guest cart(s).");
})->purpose('Delete guest carts idle for more than 30 days');

// One-off backfill: products.rating/review_count from approved reviews (KH-13).
Artisan::command('products:sync-ratings', function () {
    $ids = Product::withTrashed()->pluck('id');
    $ids->each(fn (int $id) => Review::syncProductRating($id));
    app(CatalogCache::class)->bump();

    $this->info("Synced ratings for {$ids->count()} product(s).");
})->purpose('Recompute product rating and review count from approved reviews');

Schedule::command('carts:prune')->daily();
