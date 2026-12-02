<?php

namespace Tests\Feature\Performance;

use App\Enums\StockMovementReason;
use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\WishlistItem;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\CountsQueries;
use Tests\TestCase;

/**
 * Cold (cache-miss) query budgets per endpoint, N+1 guards and the stock
 * guard. Budgets are the measured counts after Stage F; raising one needs a
 * reason in docs/performance.md.
 */
class QueryBudgetTest extends TestCase
{
    use BuildsCatalog, CountsQueries, RefreshDatabase;

    private const GUEST = '0b5a6f5e-8c7d-4e2a-9b1c-3d4e5f607182';

    public function test_cold_public_endpoints_stay_within_their_query_budgets(): void
    {
        $this->buildCatalog(20);

        $budgets = [
            '/api/v1/products' => 9,
            '/api/v1/products?category=bowls&sort=price_asc&inStockOnly=1&minPrice=1&page=1&perPage=10' => 9,
            '/api/v1/products?search=a' => 9,
            '/api/v1/products?ids=p3,p1' => 9,
            '/api/v1/products/p1' => 7,
            '/api/v1/products/p1/related' => 8,
            '/api/v1/products/p1/reviews' => 4,
            '/api/v1/products/featured' => 7,
            '/api/v1/products/bestsellers' => 7,
            '/api/v1/products/new-arrivals' => 7,
            '/api/v1/categories' => 1,
            '/api/v1/collections' => 1,
            '/api/v1/reviews' => 2,
            '/api/v1/bootstrap' => 5,
            '/api/v1/shipping/methods?country=NP' => 2,
        ];

        foreach ($budgets as $uri => $max) {
            Cache::flush();
            $this->assertQueryCountAtMost($max, fn () => $this->getJson($uri)->assertOk(), "cold GET {$uri}");
        }
    }

    public function test_cold_shopper_endpoints_stay_within_their_query_budgets(): void
    {
        $products = $this->buildCatalog(10);
        $cart = Cart::query()->create(['token' => self::GUEST, 'last_activity_at' => now()]);

        foreach ($products as $product) {
            $cart->items()->create(['product_id' => $product->id, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 1]);
            WishlistItem::query()->insert(['guest_token' => self::GUEST, 'product_id' => $product->id, 'created_at' => now()]);
        }

        $guest = ['X-Guest-Token' => self::GUEST];

        Cache::flush();
        $this->assertQueryCountAtMost(13, fn () => $this->getJson('/api/v1/cart', $guest)->assertOk(), 'GET /cart (10 lines)');
        $this->assertQueryCountAtMost(8, fn () => $this->getJson('/api/v1/wishlist', $guest)->assertOk(), 'GET /wishlist (10 items)');

        $lines = $products->map(fn (Product $p): array => ['lineId' => $p->public_id, 'productId' => $p->public_id, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 1])->all();
        $this->assertQueryCountAtMost(10, fn () => $this->postJson('/api/v1/cart/quote', ['items' => $lines, 'couponCode' => 'NOPE'])->assertOk(), 'POST /cart/quote (10 lines)');
    }

    public function test_lists_do_not_grow_queries_with_their_rows(): void
    {
        $products = $this->buildCatalog(12);
        $customer = Customer::factory()->registered()->create();
        $token = ['Authorization' => 'Bearer '.$customer->createToken('storefront', ['customer'])->plainTextToken];
        $guest = ['X-Guest-Token' => self::GUEST];
        $cart = Cart::query()->create(['token' => self::GUEST, 'last_activity_at' => now()]);

        $fill = function (int $n) use ($products, $cart, $customer): void {
            $cart->items()->delete();
            WishlistItem::query()->delete();
            Order::query()->delete();

            foreach ($products->take($n) as $product) {
                $cart->items()->create(['product_id' => $product->id, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 1]);
                WishlistItem::query()->insert(['guest_token' => self::GUEST, 'product_id' => $product->id, 'created_at' => now()]);
                Order::factory()->for($customer)->create();
            }
        };

        $measure = function (int $n, string $uri, array $headers) use ($fill): \Closure {
            return function () use ($n, $uri, $headers, $fill): void {
                $fill($n);
                Cache::flush();
                $this->app['auth']->forgetGuards();
                $this->getJson($uri, $headers)->assertOk();
            };
        };

        foreach (['/api/v1/cart' => $guest, '/api/v1/wishlist' => $guest, '/api/v1/me/orders' => $token] as $uri => $headers) {
            $small = $this->countQueries($measure(1, $uri, $headers)) - $this->countQueries(fn () => $fill(1));
            $large = $this->countQueries($measure(12, $uri, $headers)) - $this->countQueries(fn () => $fill(12));

            $this->assertLessThanOrEqual($small, $large, "{$uri}: 1 row {$small} queries, 12 rows {$large}");
        }

        $this->assertQueryCountDoesNotScale(
            fn () => $this->postJson('/api/v1/cart/quote', ['items' => [['lineId' => 'a', 'productId' => 'p1', 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 1]]])->assertOk(),
            fn () => $this->postJson('/api/v1/cart/quote', ['items' => $products->map(fn (Product $p): array => ['lineId' => $p->public_id, 'productId' => $p->public_id, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 1])->all()])->assertOk(),
            0,
            'POST /cart/quote',
        );
    }

    public function test_the_stock_guard_refuses_an_oversell_even_with_stale_instances(): void
    {
        $product = $this->buildCatalog(1)->first();

        // Another request sold most of it after this instance was loaded.
        Product::query()->whereKey($product->id)->update(['stock_quantity' => 2]);
        $this->assertSame(50, (int) $product->stock_quantity);

        try {
            app(StockService::class)->adjustMany([[$product, -3]], StockMovementReason::OrderPlaced);
            $this->fail('Oversell was not refused.');
        } catch (InsufficientStockException) {
        }

        $this->assertSame(2, (int) Product::query()->whereKey($product->id)->value('stock_quantity'));
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_the_product_contract_is_unchanged(): void
    {
        $this->buildCatalog(1);
        Product::query()->update(['compare_at_price' => null, 'compare_at_price_npr' => null, 'etsy_listing_id' => null, 'etsy_url' => null]);

        $product = $this->getJson('/api/v1/products')->assertOk()->json('products.0');

        $this->assertSame([
            'id', 'slug', 'name', 'category', 'categorySlug', 'price', 'priceNpr', 'rating', 'reviewCount',
            'image', 'images', 'shortDescription', 'description', 'specifications', 'colors', 'sizes',
            'stockStatus', 'stockCount', 'isBestseller', 'isNewArrival', 'collectionSlugs',
        ], array_keys($product));

        // Optional keys appear only when set (and the cache was bumped by the update).
        Product::query()->first()->update(['compare_at_price' => 99, 'etsy_listing_id' => '123', 'etsy_url' => 'https://www.etsy.com/listing/123']);
        $keys = array_keys($this->getJson('/api/v1/products')->json('products.0'));
        $this->assertSame(['id', 'etsyListingId', 'etsyUrl', 'slug', 'name', 'category', 'categorySlug', 'price', 'originalPrice', 'priceNpr', 'originalPriceNpr'], array_slice($keys, 0, 11));

        $this->assertSame(['products', 'total', 'source'], array_keys($this->getJson('/api/v1/products')->json()));
        $this->assertSame(['products', 'total', 'meta', 'source'], array_keys($this->getJson('/api/v1/products?page=1')->json()));
    }
}
