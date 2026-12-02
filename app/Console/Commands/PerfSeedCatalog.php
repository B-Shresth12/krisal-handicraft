<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\GuardsPerfDatabase;
use App\Services\CurrencyConverter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Bulk-inserts a large synthetic catalog (every identifier prefixed `perf-`)
 * into a `_perf` database for EXPLAIN and benchmarks. Deterministic (fixed
 * seed), so runs are comparable.
 */
class PerfSeedCatalog extends Command
{
    use GuardsPerfDatabase;

    protected $signature = 'perf:seed-catalog
        {--products=5000 : Products to create}
        {--reviews=5 : Approved reviews per product}
        {--orders=2000 : Orders (3 lines each) to create}';

    protected $description = 'Seed a large synthetic perf- catalog into a _perf database';

    private const CHUNK = 500;

    public function handle(CurrencyConverter $converter): int
    {
        if ($this->refusesToRun()) {
            return self::FAILURE;
        }

        if (DB::table('products')->where('public_id', 'like', 'perf-%')->exists()) {
            $this->error('A synthetic catalog already exists; run perf:purge first.');

            return self::FAILURE;
        }

        mt_srand(42);
        $now = now();
        $products = max(1, (int) $this->option('products'));
        $reviewsPer = max(0, (int) $this->option('reviews'));
        $orders = max(0, (int) $this->option('orders'));
        $words = ['Singing', 'Bowl', 'Buddha', 'Statue', 'Mandala', 'Thangka', 'Brass', 'Copper', 'Hand-hammered', 'Tibetan', 'Prayer', 'Wheel', 'Incense', 'Lotus', 'Ganesh', 'Dorje', 'Bell', 'Gold', 'Silver', 'Healing'];

        // Checkout needs a zone; perf- named so perf:purge removes it (methods cascade).
        $zoneId = DB::table('shipping_zones')->insertGetId(['name' => 'perf-worldwide', 'is_worldwide' => true, 'sort_order' => 999, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('shipping_methods')->insert([
            ['shipping_zone_id' => $zoneId, 'code' => 'standard', 'name' => 'Standard', 'delivery_time' => '7-14 days', 'price' => 15, 'free_threshold' => 150, 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['shipping_zone_id' => $zoneId, 'code' => 'express', 'name' => 'Express', 'delivery_time' => '3-5 days', 'price' => 35, 'free_threshold' => null, 'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $categoryIds = $this->insertNamed('categories', 'perf-cat-', 'Perf Category ', 12, $now);
        $collectionIds = $this->insertNamed('collections', 'perf-col-', 'Perf Collection ', 20, $now, ['is_featured' => false]);

        $bar = $this->output->createProgressBar($products);

        for ($start = 1; $start <= $products; $start += self::CHUNK) {
            $end = min($products, $start + self::CHUNK - 1);
            $rows = [];

            for ($i = $start; $i <= $end; $i++) {
                $name = sprintf('%s %s %s %d', $words[$i % 20], $words[($i * 7) % 20], $words[($i * 13) % 20], $i);

                $rows[] = [
                    'public_id' => 'perf-'.$i,
                    'slug' => 'perf-product-'.$i,
                    'name' => $name,
                    'short_description' => 'Handmade in Nepal: '.mb_strtolower($name),
                    'description' => str_repeat('Crafted by artisans in the Kathmandu valley using traditional methods. ', 6),
                    'price' => mt_rand(1000, 50000) / 100,
                    'category_id' => $categoryIds[$i % count($categoryIds)],
                    'stock_quantity' => mt_rand(0, 80),
                    'rating' => mt_rand(30, 50) / 10,
                    'review_count' => $reviewsPer,
                    'is_bestseller' => $i % 7 === 0,
                    'is_new_arrival' => $i % 5 === 0,
                    'is_active' => $i % 20 !== 0,
                    'sort_order' => $i,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('products')->insert($rows);
            $ids = DB::table('products')->whereBetween('sort_order', [$start, $end])->where('public_id', 'like', 'perf-%')->pluck('id', 'public_id');

            $this->insertChildren($ids->all(), $collectionIds, $reviewsPer, $now);
            $bar->advance(count($rows));
        }

        $bar->finish();
        $this->newLine();

        $this->insertOrders($orders, $products, $converter->rate(), $now);

        // Bulk inserts leave InnoDB statistics stale; refresh them so EXPLAIN
        // shows the plans a long-lived production table would get.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('analyze table products, product_images, product_colors, product_sizes, product_specifications, collection_product, categories, collections, reviews, customers, orders, order_items');
        }

        $this->info(sprintf('Seeded %d products, %d reviews, %d orders (all perf- prefixed).', $products, $products * $reviewsPer, $orders));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<int, int>
     */
    private function insertNamed(string $table, string $slugPrefix, string $namePrefix, int $count, mixed $now, array $extra = []): array
    {
        DB::table($table)->insert(array_map(fn (int $i): array => [
            'slug' => $slugPrefix.$i,
            'name' => $namePrefix.$i,
            'sort_order' => $i,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            ...$extra,
        ], range(1, $count)));

        return DB::table($table)->where('slug', 'like', $slugPrefix.'%')->orderBy('id')->pluck('id')->all();
    }

    /**
     * @param  array<string, int>  $ids  public_id => id
     * @param  array<int, int>  $collectionIds
     */
    private function insertChildren(array $ids, array $collectionIds, int $reviewsPer, mixed $now): void
    {
        $images = $colors = $sizes = $specs = $pivot = $reviews = [];

        foreach ($ids as $publicId => $id) {
            for ($n = 1; $n <= 3; $n++) {
                $images[] = ['product_id' => $id, 'path' => "perf/{$publicId}-{$n}.jpg", 'sort_order' => $n, 'created_at' => $now, 'updated_at' => $now];
                $specs[] = ['product_id' => $id, 'label' => "Spec {$n}", 'value' => "Value {$n}", 'sort_order' => $n, 'created_at' => $now, 'updated_at' => $now];
            }

            foreach (['Bronze' => '#A87C4F', 'Gold' => '#D49A56'] as $n => $hex) {
                $colors[] = ['product_id' => $id, 'name' => $n, 'hex' => $hex, 'sort_order' => count($colors) % 2 + 1, 'created_at' => $now, 'updated_at' => $now];
            }

            foreach (['Small', 'Large'] as $n => $label) {
                $sizes[] = ['product_id' => $id, 'label' => $label, 'sort_order' => $n + 1, 'created_at' => $now, 'updated_at' => $now];
            }

            $first = $id % count($collectionIds);
            $pivot[] = ['collection_id' => $collectionIds[$first], 'product_id' => $id];
            $pivot[] = ['collection_id' => $collectionIds[($first + 1) % count($collectionIds)], 'product_id' => $id];

            for ($r = 1; $r <= $reviewsPer; $r++) {
                $reviews[] = [
                    'source_ref' => "perf-review-{$publicId}-{$r}",
                    'product_id' => $id,
                    'product_public_id' => $publicId,
                    'product_title' => $publicId,
                    'author_name' => "Perf Reviewer {$r}",
                    'rating' => mt_rand(3, 5),
                    'comment' => 'Beautiful piece, arrived well packed and sounds wonderful.',
                    'reviewed_at' => $now->copy()->subDays(mt_rand(0, 700)),
                    'status' => 'approved',
                    'source' => 'storefront',
                    'is_featured' => $r === 1 && $id % 50 === 0,
                    'sort_order' => $r,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (['product_images' => $images, 'product_colors' => $colors, 'product_sizes' => $sizes, 'product_specifications' => $specs, 'collection_product' => $pivot, 'reviews' => $reviews] as $table => $rows) {
            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    private function insertOrders(int $orders, int $products, float $rate, mixed $now): void
    {
        if ($orders === 0) {
            return;
        }

        $customers = max(1, intdiv($orders, 2));

        foreach (array_chunk(range(1, $customers), 1000) as $chunk) {
            DB::table('customers')->insert(array_map(fn (int $i): array => [
                'name' => "Perf Customer {$i}",
                'email' => "perf-{$i}@example.test",
                'country' => 'US',
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }

        $customerIds = DB::table('customers')->where('email', 'like', 'perf-%')->orderBy('id')->pluck('id')->all();
        $productIds = DB::table('products')->where('public_id', 'like', 'perf-%')->orderBy('id')->pluck('id')->all();
        $address = json_encode(['fullName' => 'Perf Customer', 'email' => 'perf@example.test', 'phone' => '0000000000', 'address' => '1 Perf Street', 'city' => 'Perf City', 'province' => 'Perf', 'postalCode' => '00000', 'country' => 'United States']);

        for ($start = 1; $start <= $orders; $start += self::CHUNK) {
            $rows = [];

            foreach (range($start, min($orders, $start + self::CHUNK - 1)) as $i) {
                $rows[] = [
                    'reference' => sprintf('PERF-%06d', $i),
                    'customer_id' => $customerIds[$i % count($customerIds)],
                    'status' => 'pending',
                    'payment_status' => 'pending',
                    'payment_provider' => 'cod',
                    'display_currency' => 'USD',
                    'exchange_rate' => $rate,
                    'subtotal_usd' => 90, 'subtotal_npr' => (int) round(90 * $rate),
                    'discount_usd' => 0, 'discount_npr' => 0,
                    'shipping_usd' => 15, 'shipping_npr' => (int) round(15 * $rate),
                    'tax_usd' => 0, 'tax_npr' => 0,
                    'total_usd' => 105, 'total_npr' => (int) round(105 * $rate),
                    'shipping_address' => $address,
                    'billing_address' => $address,
                    'shipping_country' => 'US',
                    'placed_at' => $now->copy()->subMinutes(mt_rand(0, 525600)),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('orders')->insert($rows);
        }

        $orderIds = DB::table('orders')->where('reference', 'like', 'PERF-%')->pluck('id')->all();

        foreach (array_chunk($orderIds, 300) as $chunk) {
            $items = [];

            foreach ($chunk as $orderId) {
                for ($n = 0; $n < 3; $n++) {
                    $productId = $productIds[($orderId * 3 + $n) % count($productIds)];
                    $items[] = [
                        'order_id' => $orderId,
                        'product_id' => $productId,
                        'product_public_id' => 'perf-'.$productId,
                        'product_name' => 'Perf product',
                        'quantity' => 1,
                        'unit_price_usd' => 30, 'unit_price_npr' => (int) round(30 * $rate),
                        'line_total_usd' => 30, 'line_total_npr' => (int) round(30 * $rate),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            DB::table('order_items')->insert($items);
        }
    }
}
