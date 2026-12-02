<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The store no longer references its former marketplace listing:
 * - drops the listing reference columns on products and store settings,
 * - renames the review source `etsy` to `imported`,
 * - gives every product a `kh-00001` style public id (in catalogue order) and
 *   rewrites the public-id snapshots on reviews and order items to match.
 *
 * down() restores the columns (empty) and the review source; the dropped values
 * and the old product ids cannot be restored.
 */
return new class extends Migration
{
    private const PRODUCT_COLUMNS = ['etsy_listing_id', 'etsy_url'];

    private const SETTING_COLUMNS = ['etsy_shop_name', 'etsy_url', 'etsy_shop_url', 'metric_on_etsy_since'];

    public function up(): void
    {
        $this->dropExisting('products', self::PRODUCT_COLUMNS);
        $this->dropExisting('store_settings', self::SETTING_COLUMNS);

        DB::table('reviews')->where('source', 'etsy')->update(['source' => 'imported']);

        // Seeded copy that named the marketplace (matches database/seeders/data/catalog.json).
        DB::table('products')
            ->where('short_description', 'like', '%verified Etsy buyers%')
            ->update(['short_description' => DB::raw("REPLACE(short_description, 'verified Etsy buyers', 'verified buyers')")]);

        DB::transaction(function (): void {
            // Synthetic benchmark rows (perf-*) and already-migrated rows keep their ids.
            $products = DB::table('products')
                ->where('public_id', 'not like', 'perf-%')
                ->where('public_id', 'not like', 'kh-%')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'public_id']);

            $next = (int) DB::table('products')
                ->where('public_id', 'like', 'kh-%')
                ->pluck('public_id')
                ->map(fn (string $id): int => (int) substr($id, 3))
                ->max();

            foreach ($products as $product) {
                $newId = sprintf('kh-%05d', ++$next);

                DB::table('products')->where('id', $product->id)->update(['public_id' => $newId]);
                DB::table('reviews')->where('product_public_id', $product->public_id)->update(['product_public_id' => $newId]);
                DB::table('order_items')->where('product_public_id', $product->public_id)->update(['product_public_id' => $newId]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            foreach (self::PRODUCT_COLUMNS as $column) {
                if (! Schema::hasColumn('products', $column)) {
                    $table->string($column)->nullable();
                }
            }
        });

        Schema::table('store_settings', function (Blueprint $table): void {
            foreach (self::SETTING_COLUMNS as $column) {
                if (! Schema::hasColumn('store_settings', $column)) {
                    $table->string($column)->nullable();
                }
            }
        });

        DB::table('reviews')->where('source', 'imported')->update(['source' => 'etsy']);
    }

    /**
     * @param  list<string>  $columns
     */
    private function dropExisting(string $table, array $columns): void
    {
        $existing = array_values(array_filter($columns, fn (string $column): bool => Schema::hasColumn($table, $column)));

        if ($existing !== []) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($existing));
        }
    }
};
