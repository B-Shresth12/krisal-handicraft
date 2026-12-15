<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SizeVariantsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_sizes_take_the_product_prices_and_the_first_size_takes_the_stock(): void
    {
        Artisan::call('migrate:rollback', ['--path' => 'database/migrations/2026_12_15_000001_add_prices_and_stock_to_product_sizes.php']);

        $now = now();
        $productId = DB::table('products')->insertGetId([
            'public_id' => 'kh-00001', 'slug' => 'bowl', 'name' => 'Bowl', 'price' => 245, 'price_npr' => 33000,
            'category_id' => Category::factory()->create()->id, 'stock_quantity' => 7, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $large = DB::table('product_sizes')->insertGetId(['product_id' => $productId, 'label' => '7 Inch', 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now]);
        $small = DB::table('product_sizes')->insertGetId(['product_id' => $productId, 'label' => '6 Inch', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $orderId = DB::table('orders')->insertGetId([
            'reference' => 'KRISAL-2026-00001', 'customer_id' => DB::table('customers')->insertGetId(['name' => 'A', 'email' => 'a@example.com', 'created_at' => $now, 'updated_at' => $now]),
            'status' => 'pending', 'payment_status' => 'pending', 'subtotal_usd' => 245, 'subtotal_npr' => 33000, 'total_usd' => 245, 'total_npr' => 33000,
            'shipping_address' => '{}', 'billing_address' => '{}', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('order_items')->insert([
            'order_id' => $orderId, 'product_id' => $productId, 'product_public_id' => 'kh-00001', 'product_name' => 'Bowl', 'size_label' => '7 INCH',
            'quantity' => 1, 'unit_price_usd' => 245, 'unit_price_npr' => 33000, 'line_total_usd' => 245, 'line_total_npr' => 33000, 'created_at' => $now, 'updated_at' => $now,
        ]);

        Artisan::call('migrate');

        $sizes = DB::table('product_sizes')->get()->keyBy('id');
        $this->assertEquals([245, 33000, 7], [$sizes[$small]->price, $sizes[$small]->price_npr, $sizes[$small]->stock_quantity]);
        $this->assertEquals([245, 33000, 0], [$sizes[$large]->price, $sizes[$large]->price_npr, $sizes[$large]->stock_quantity]);
        $this->assertEquals($large, DB::table('order_items')->value('product_size_id'));
    }
}
