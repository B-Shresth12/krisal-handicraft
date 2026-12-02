<?php

use App\Models\Cart;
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

Schedule::command('carts:prune')->daily();
