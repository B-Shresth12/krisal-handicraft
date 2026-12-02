<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Composite indexes for the storefront API's hot queries (see
     * docs/indexes.md). Every catalog query filters `is_active = 1 AND
     * deleted_at IS NULL` and then sorts, so those two equality columns lead
     * and the sort columns follow. Mixed-direction sorts (`x DESC, sort_order
     * ASC`) get descending key parts so MySQL 8 can avoid a filesort.
     *
     * @var array<string, array<int, array{0: string, 1: string}>>
     */
    private array $raw = [
        'products' => [
            ['products_active_sort_idx', 'is_active, deleted_at, sort_order'],
            ['products_active_price_idx', 'is_active, deleted_at, price, sort_order'],
            ['products_active_price_desc_idx', 'is_active, deleted_at, price desc, sort_order'],
            ['products_active_bestseller_idx', 'is_active, deleted_at, is_bestseller desc, sort_order'],
            ['products_active_new_arrival_idx', 'is_active, deleted_at, is_new_arrival desc, sort_order'],
            ['products_active_rating_idx', 'is_active, deleted_at, rating desc, sort_order'],
            // category_id is not the leading column on purpose: MySQL would
            // otherwise silently drop the implicit products_category_id_foreign.
            ['products_category_active_sort_idx', 'is_active, deleted_at, category_id, sort_order'],
        ],
    ];

    /**
     * @var array<string, array<int, array{0: string, 1: array<int, string>}>>
     */
    private array $plain = [
        'product_images' => [['product_images_product_sort_idx', ['product_id', 'sort_order']]],
        'product_colors' => [['product_colors_product_sort_idx', ['product_id', 'sort_order']]],
        'product_sizes' => [['product_sizes_product_sort_idx', ['product_id', 'sort_order']]],
        'product_specifications' => [['product_specifications_product_sort_idx', ['product_id', 'sort_order']]],
        'categories' => [['categories_active_sort_idx', ['is_active', 'sort_order']]],
        'collections' => [['collections_active_sort_idx', ['is_active', 'sort_order']]],
        'reviews' => [
            ['reviews_status_sort_idx', ['status', 'sort_order']],
            ['reviews_status_featured_sort_idx', ['status', 'is_featured', 'sort_order']],
            ['reviews_product_status_reviewed_idx', ['product_id', 'status', 'reviewed_at']],
        ],
        'orders' => [['orders_customer_placed_idx', ['customer_id', 'placed_at']]],
    ];

    public function up(): void
    {
        foreach ($this->raw as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes): void {
                foreach ($indexes as [$name, $expression]) {
                    $blueprint->rawIndex($expression, $name);
                }
            });
        }

        foreach ($this->plain as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes): void {
                foreach ($indexes as [$name, $columns]) {
                    $blueprint->index($columns, $name);
                }
            });
        }
    }

    /**
     * MySQL drops the implicit foreign-key index on orders.customer_id once
     * orders_customer_placed_idx (leading customer_id) exists, and refuses to
     * drop the composite while the FK needs it. So the original FK index is
     * recreated first, which restores the exact pre-migration index set.
     * Idempotent, so a half-finished rollback can be re-run.
     */
    public function down(): void
    {
        foreach (['orders' => 'customer_id', 'products' => 'category_id'] as $table => $column) {
            $name = "{$table}_{$column}_foreign";

            if (! Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($column, $name));
            }
        }

        foreach ([...$this->raw, ...$this->plain] as $table => $indexes) {
            foreach ($indexes as [$name]) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
                }
            }
        }
    }
};
