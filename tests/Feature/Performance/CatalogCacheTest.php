<?php

namespace Tests\Feature\Performance;

use App\Enums\ReviewStatus;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Support\CatalogCache;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\CountsQueries;
use Tests\TestCase;

class CatalogCacheTest extends TestCase
{
    use BuildsCatalog, CountsQueries, RefreshDatabase;

    /**
     * @return array<int, string>
     */
    public static function cachedEndpoints(): array
    {
        return [
            '/api/v1/products',
            '/api/v1/products?category=x&sort=price_desc&page=1&perPage=5',
            '/api/v1/products/p1',
            '/api/v1/products/p1/related',
            '/api/v1/products/p1/reviews',
            '/api/v1/products/featured',
            '/api/v1/products/bestsellers',
            '/api/v1/products/new-arrivals',
            '/api/v1/categories',
            '/api/v1/collections',
            '/api/v1/reviews',
            '/api/v1/pages/about',
            '/api/v1/bootstrap',
        ];
    }

    public function test_warm_hits_run_no_sql_and_return_the_same_body(): void
    {
        $this->buildCatalog(6);

        foreach (self::cachedEndpoints() as $uri) {
            $cold = $this->getJson($uri)->assertOk()->getContent();

            $warm = null;
            $this->assertQueryCountAtMost(0, function () use ($uri, &$warm): void {
                $warm = $this->getJson($uri)->assertOk()->getContent();
            }, "warm GET {$uri}");

            $this->assertSame($cold, $warm, $uri);
        }
    }

    public function test_public_responses_carry_an_etag_and_answer_304(): void
    {
        $this->buildCatalog(2);

        // With the CDN country header, the body depends only on that header: shareable, keyed by Vary.
        $cdn = ['CF-IPCountry' => 'US'];
        $response = $this->getJson('/api/v1/products', $cdn)->assertOk();
        $etag = $response->headers->get('ETag');

        $this->assertNotNull($etag);
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('CF-IPCountry', (string) $response->headers->get('Vary'));
        $this->assertStringContainsString('max-age=0, must-revalidate', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('s-maxage=60', (string) $response->headers->get('Cache-Control'));

        $notModified = $this->getJson('/api/v1/products', [...$cdn, 'If-None-Match' => $etag]);
        $notModified->assertStatus(304);
        $this->assertSame('', $notModified->getContent());

        $this->getJson('/api/v1/products', [...$cdn, 'If-None-Match' => '"stale"'])->assertOk();
    }

    public function test_the_server_cache_is_kept_per_currency(): void
    {
        $this->buildCatalog(1);

        $usd = $this->getJson('/api/v1/products', ['CF-IPCountry' => 'US'])->json('products.0');
        $npr = $this->getJson('/api/v1/products', ['CF-IPCountry' => 'NP'])->json('products.0');
        $usdAgain = $this->getJson('/api/v1/products', ['CF-IPCountry' => 'US'])->json('products.0');

        $this->assertSame('USD', $usd['currency']);
        $this->assertSame('NPR', $npr['currency']);
        $this->assertSame($usd, $usdAgain);
    }

    public function test_geoip_priced_responses_are_never_shared(): void
    {
        $this->buildCatalog(1);
        Http::fake(['*' => Http::response(['country' => 'NP'])]);

        $response = $this->withServerVariables(['REMOTE_ADDR' => '27.34.16.5'])->getJson('/api/v1/products')->assertOk();

        $this->assertSame('NPR', $response->json('products.0.currency'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('s-maxage', (string) $response->headers->get('Cache-Control'));
    }

    public function test_country_dependent_responses_vary_on_the_country_header(): void
    {
        $this->buildCatalog(1);

        $np = $this->getJson('/api/v1/bootstrap', ['CF-IPCountry' => 'NP'])->assertOk();
        $us = $this->getJson('/api/v1/bootstrap', ['CF-IPCountry' => 'US'])->assertOk();

        $this->assertStringContainsString('CF-IPCountry', (string) $np->headers->get('Vary'));
        $this->assertSame('NPR', $np->json('currency.suggested'));
        $this->assertSame('USD', $us->json('currency.suggested'));
        $this->assertNotSame($np->headers->get('ETag'), $us->headers->get('ETag'));

    }

    public function test_personal_and_write_responses_are_never_stored(): void
    {
        $this->buildCatalog(1);

        $cart = $this->getJson('/api/v1/cart', ['X-Guest-Token' => '0b5a6f5e-8c7d-4e2a-9b1c-3d4e5f607182'])->assertOk();
        $this->assertStringContainsString('no-store', (string) $cart->headers->get('Cache-Control'));
        $this->assertStringContainsString('Authorization', (string) $cart->headers->get('Vary'));
        $this->assertStringContainsString('X-Guest-Token', (string) $cart->headers->get('Vary'));
        $this->assertNull($cart->headers->get('ETag'));

        $quote = $this->postJson('/api/v1/cart/quote', ['items' => []]);
        $this->assertStringContainsString('no-store', (string) $quote->headers->get('Cache-Control'));

        $missing = $this->getJson('/api/v1/products/nope')->assertNotFound();
        $this->assertStringContainsString('no-store', (string) $missing->headers->get('Cache-Control'));
    }

    public function test_equivalent_queries_share_one_entry_and_long_searches_bypass_the_cache(): void
    {
        $this->buildCatalog(2);

        $this->getJson('/api/v1/products?sort=price_asc&limit=5')->assertOk();
        $this->assertQueryCountAtMost(0, fn () => $this->getJson('/api/v1/products?limit=5&sort=price_asc&search=')->assertOk(), 'reordered params');

        $long = '/api/v1/products?search='.str_repeat('a', CatalogCache::MAX_CACHED_SEARCH_LENGTH + 1);
        $this->getJson($long)->assertOk();
        $this->assertGreaterThan(0, $this->countQueries(fn () => $this->getJson($long)->assertOk()));
    }

    public function test_admin_product_edit_invalidates_lists_and_detail(): void
    {
        $this->buildCatalog(2);
        $this->getJson('/api/v1/products')->assertJsonPath('products.0.name', Product::query()->where('public_id', 'p1')->value('name'));
        $this->getJson('/api/v1/products/p1')->assertOk();

        Product::query()->where('public_id', 'p1')->first()->update(['name' => 'Renamed Bowl', 'price' => 12.5]);

        $this->getJson('/api/v1/products')->assertJsonPath('products.0.name', 'Renamed Bowl');
        $this->getJson('/api/v1/products/p1')->assertJsonPath('product.price', 12.5);
    }

    public function test_child_rows_and_pivot_sync_invalidate_the_cache(): void
    {
        $products = $this->buildCatalog(1);
        $product = $products->first();

        $this->getJson('/api/v1/products/p1')->assertJsonCount(2, 'product.colors');

        $product->colors()->create(['name' => 'Silver', 'hex' => '#C0C0C0', 'sort_order' => 3]);
        $this->getJson('/api/v1/products/p1')->assertJsonCount(3, 'product.colors');

        $fresh = Collection::factory()->create(['slug' => 'brand-new', 'is_active' => true]);
        $product->collections()->sync([$fresh->id]); // what the admin Select does; no product event
        $this->getJson('/api/v1/products/p1')->assertJsonPath('product.collectionSlugs', ['brand-new']);

        $product->collections()->detach();
        $this->getJson('/api/v1/products/p1')->assertJsonPath('product.collectionSlugs', []);
    }

    public function test_checkout_and_cancellation_refresh_the_cached_stock(): void
    {
        $this->buildCatalog(1);
        $this->getJson('/api/v1/products/p1')->assertJsonPath('product.stockCount', 50);

        $this->postJson('/api/v1/orders', [
            'items' => [['productId' => 'p1', 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 3]],
            'paymentMethod' => 'cod', 'currency' => 'USD', 'useShippingForBilling' => true,
            'shippingAddress' => ['fullName' => 'Bijay Shrestha', 'email' => 'b@example.com', 'phone' => '9841000000', 'address' => 'Thamel Marg 12', 'city' => 'Kathmandu', 'province' => 'Bagmati', 'postalCode' => '44600', 'country' => 'Nepal'],
        ])->assertCreated();

        $this->getJson('/api/v1/products/p1')->assertJsonPath('product.stockCount', 47);
    }

    public function test_review_moderation_and_category_changes_invalidate(): void
    {
        $products = $this->buildCatalog(1);
        $count = count($this->getJson('/api/v1/reviews')->json('reviews'));

        Review::factory()->create(['product_id' => $products->first()->id, 'status' => ReviewStatus::Approved]);
        $this->assertCount($count + 1, $this->getJson('/api/v1/reviews')->json('reviews'));

        $category = Category::query()->first();
        $this->getJson('/api/v1/categories')->assertOk();
        $category->update(['name' => 'Renamed Category']);
        $this->assertContains('Renamed Category', array_column($this->getJson('/api/v1/categories')->json('categories'), 'name'));
    }

    public function test_filament_reordering_bumps_the_version(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
        $this->buildCatalog(2);

        $this->getJson('/api/v1/products')->assertJsonPath('products.0.id', 'p1');

        [$first, $second] = Product::query()->orderBy('sort_order')->get()->all();
        Livewire::test(ListProducts::class)->call('reorderTable', [$second->id, $first->id]);

        $this->getJson('/api/v1/products')->assertJsonPath('products.0.id', 'p2');
    }

    public function test_bumps_wait_for_commit_and_rollbacks_bump_nothing(): void
    {
        $cache = app(CatalogCache::class);
        $start = $cache->version();

        DB::transaction(function () use ($cache, $start): void {
            $cache->bump();
            $this->assertSame($start, $cache->version(), 'no bump before commit');
        });
        $this->assertSame($start + 1, $cache->version());

        try {
            DB::transaction(function () use ($cache): void {
                $cache->bump();
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame($start + 1, $cache->version());
    }
}
