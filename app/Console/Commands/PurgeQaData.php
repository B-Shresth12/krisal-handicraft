<?php

namespace App\Console\Commands;

use App\Enums\StockMovementReason;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Review;
use App\Services\StockService;
use App\Support\CatalogCache;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Removes QA-TEST rows (name "QA-TEST…" or email "qa-test…") and puts back the
 * stock their orders took. Dashboard revenue, best-sellers and customer
 * lifetime spend are computed from orders, so they follow on their own.
 * Dry run unless --force.
 */
class PurgeQaData extends Command
{
    protected $signature = 'shop:purge-qa-data {--force : Delete the rows instead of only counting them}';

    protected $description = 'Delete QA-TEST customers, orders, products, newsletter and contact rows, and restore stock taken by test orders';

    public function handle(StockService $stock, CatalogCache $cache): int
    {
        $customers = fn (): Builder => DB::table('customers')
            ->where('name', 'like', 'QA-TEST%')->orWhere('email', 'like', 'qa-test%');
        $orderIds = DB::table('orders')->whereIn('customer_id', $customers()->select('id'))->pluck('id');
        $products = fn (): Builder => DB::table('products')->where('name', 'like', 'QA-TEST%');
        $newsletter = fn (): Builder => DB::table('newsletter_subscribers')->where('email', 'like', 'qa-test%');
        $reviews = fn () => Review::query()
            ->whereIn('customer_id', $customers()->select('id'))->orWhere('author_name', 'like', 'QA-TEST%');
        $contact = fn (): Builder => DB::table('contact_messages')
            ->where('name', 'like', 'QA-TEST%')->orWhere('email', 'like', 'qa-test%');

        // Net stock each real product (or size) lost to test orders (placed minus restocked).
        $restock = DB::table('stock_movements')
            ->whereIn('order_id', $orderIds)
            ->whereNotIn('product_id', $products()->select('id'))
            ->groupBy('product_id', 'product_size_id')
            ->selectRaw('product_id, product_size_id, -sum(delta) as qty')
            ->get()
            ->filter(fn ($row): bool => (int) $row->qty !== 0);

        $this->line('Orders:     '.DB::table('orders')->whereIn('id', $orderIds)->pluck('reference')->implode(', '));
        $this->line('Customers:  '.$customers()->count());
        $this->line('Products:   '.$products()->pluck('name')->implode(', '));
        $this->line('Reviews:    '.$reviews()->count());
        $this->line('Newsletter: '.$newsletter()->count());
        $this->line('Contact:    '.$contact()->count());
        foreach ($restock as $row) {
            $this->line(sprintf('Restock product #%d%s by %+d', $row->product_id, $row->product_size_id ? " size #{$row->product_size_id}" : '', $row->qty));
        }

        if (! $this->option('force')) {
            $this->warn('Dry run. Re-run with --force to delete.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($stock, $restock, $orderIds, $customers, $products, $reviews, $newsletter, $contact): void {
            foreach ($restock as $row) {
                $size = $row->product_size_id ? ProductSize::query()->find($row->product_size_id) : null;

                // A deleted size has no stock left to restore.
                if ($row->product_size_id && $size === null) {
                    continue;
                }

                $stock->adjust(Product::withTrashed()->findOrFail($row->product_id), (int) $row->qty, StockMovementReason::Manual, 'Reversed QA-TEST orders (shop:purge-qa-data)', size: $size);
            }

            $reviews()->get()->each->delete(); // model delete re-syncs product ratings
            // order_id is nullOnDelete on movements, so drop them before the orders.
            DB::table('stock_movements')->whereIn('order_id', $orderIds)->delete();
            DB::table('orders')->whereIn('id', $orderIds)->delete(); // items and payments cascade
            $customers()->delete(); // carts, wishlist, addresses cascade
            $products()->delete(); // force-deletes soft-deleted rows too; movements and images cascade
            $newsletter()->delete();
            $contact()->delete();
        });

        $cache->bump();
        $this->info('QA-TEST data removed.');

        return self::SUCCESS;
    }
}
