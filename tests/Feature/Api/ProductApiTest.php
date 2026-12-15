<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, string>
     */
    private function productKeys(): array
    {
        $keys = [
            'id',
            'slug',
            'name',
            'category',
            'categorySlug',
            'price',
            'currency',
            'rating',
            'reviewCount',
            'image',
            'images',
            'shortDescription',
            'description',
            'specifications',
            'colors',
            'sizes',
            'stockStatus',
            'stockCount',
            'isBestseller',
            'isNewArrival',
            'collectionSlugs',
        ];

        return $keys;
    }

    private function makeProduct(array $attributes = []): Product
    {
        $category = Category::factory()->create([
            'name' => 'Chakra Sets',
            'slug' => 'chakra-set',
        ]);

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'public_id' => 'kh-00001',
            'slug' => 'full-moon-chakra-set',
            'name' => 'Full Moon Chakra Singing Bowl Set',
            'price' => 902.99,
            'compare_at_price' => 1289.99,
            'stock_quantity' => 5,
            'rating' => 4.9,
            'review_count' => 12,
            'is_bestseller' => true,
            'is_new_arrival' => false,
            ...$attributes,
        ]);

        $product->images()->createMany([
            ['path' => 'catalog/first.jpg', 'sort_order' => 0],
            ['path' => 'catalog/second.jpg', 'sort_order' => 1],
        ]);

        $product->colors()->createMany([
            ['name' => 'Full Moon Bronze Patina', 'hex' => '#A87C4F', 'sort_order' => 0],
        ]);

        $product->sizes()->create(['label' => 'Complete 7-Bowl Set', 'price' => $product->price, 'price_npr' => $product->price_npr, 'stock_quantity' => $product->stock_quantity, 'sort_order' => 0]);

        $product->specifications()->createMany([
            ['label' => 'Origin', 'value' => 'Kathmandu, Nepal', 'sort_order' => 0],
            ['label' => 'Tuning', 'value' => 'Tuned CDEFGAB', 'sort_order' => 1],
        ]);

        $collection = Collection::factory()->create([
            'slug' => 'chakra-set',
            'name' => 'Chakra Sets',
            'sort_order' => 1,
        ]);

        $product->collections()->attach($collection);

        return $product->refresh();
    }

    public function test_products_index_returns_the_full_product_shape(): void
    {
        $product = $this->makeProduct();

        $response = $this->getJson('/api/v1/products');

        $response->assertOk()
            ->assertJsonPath('source', 'LARAVEL_API')
            ->assertJsonPath('total', 1);

        $payload = $response->json('products.0');

        $this->assertSame($this->productKeys(), array_keys($payload));

        $this->assertSame('kh-00001', $payload['id']);
        $this->assertSame('full-moon-chakra-set', $payload['slug']);
        $this->assertSame('Chakra Sets', $payload['category']);
        $this->assertSame('chakra-set', $payload['categorySlug']);
        $this->assertIsFloat($payload['price']);
        $this->assertSame(902.99, $payload['price']);
        $this->assertSame('USD', $payload['currency']);
        $this->assertIsFloat($payload['rating']);
        $this->assertSame(4.9, $payload['rating']);
        $this->assertSame(12, $payload['reviewCount']);
        $this->assertSame(Storage::disk('public')->url('catalog/first.jpg'), $payload['image']);
        $this->assertSame([
            Storage::disk('public')->url('catalog/first.jpg'),
            Storage::disk('public')->url('catalog/second.jpg'),
        ], $payload['images']);
        $this->assertSame(['Origin' => 'Kathmandu, Nepal', 'Tuning' => 'Tuned CDEFGAB'], $payload['specifications']);
        $this->assertSame([['name' => 'Full Moon Bronze Patina', 'hex' => '#A87C4F']], $payload['colors']);
        $this->assertSame([['label' => 'Complete 7-Bowl Set', 'price' => 902.99, 'stockStatus' => 'in_stock', 'stockCount' => 5]], $payload['sizes']);
        $this->assertSame('in_stock', $payload['stockStatus']);
        $this->assertSame(5, $payload['stockCount']);
        $this->assertTrue($payload['isBestseller']);
        $this->assertFalse($payload['isNewArrival']);
        $this->assertSame(['chakra-set'], $payload['collectionSlugs']);
    }

    public function test_only_the_visitors_currency_is_sent(): void
    {
        $product = $this->makeProduct();

        $usd = $this->getJson('/api/v1/products/'.$product->public_id, ['CF-IPCountry' => 'US'])->assertOk();
        $npr = $this->getJson('/api/v1/products/'.$product->public_id, ['CF-IPCountry' => 'NP'])->assertOk();

        $this->assertSame(['price' => 902.99, 'currency' => 'USD'], array_intersect_key($usd->json('product'), ['price' => 0, 'currency' => 0]));
        $this->assertSame(['price' => 121904, 'currency' => 'NPR'], array_intersect_key($npr->json('product'), ['price' => 0, 'currency' => 0]));

        // Neither body carries the other region's amount or the compare-at price.
        foreach ([$usd, $npr] as $response) {
            $this->assertSame($this->productKeys(), array_keys($response->json('product')));
            $this->assertStringNotContainsString('Npr', (string) $response->getContent());
            $this->assertStringNotContainsString('originalPrice', (string) $response->getContent());
        }
    }

    public function test_empty_specifications_are_encoded_as_a_json_object(): void
    {
        $product = Product::factory()->create(['public_id' => '555']);
        $product->specifications()->delete();

        $response = $this->getJson('/api/v1/products/555')->assertOk();

        $this->assertStringContainsString('"specifications":{}', $response->getContent());
        $this->assertStringNotContainsString('"specifications":[]', $response->getContent());
    }

    public function test_a_product_is_reachable_by_public_id_and_slug(): void
    {
        $product = $this->makeProduct();

        $this->getJson('/api/v1/products/'.$product->public_id)
            ->assertOk()
            ->assertJsonPath('product.id', 'kh-00001');

        $this->getJson('/api/v1/products/'.$product->slug)
            ->assertOk()
            ->assertJsonPath('product.id', 'kh-00001');
    }

    public function test_unknown_product_returns_the_contract_404_body(): void
    {
        $response = $this->getJson('/api/v1/products/nope');

        $response->assertNotFound()
            ->assertExactJson([
                'product' => null,
                'message' => 'Product not found.',
                'source' => 'LARAVEL_API',
            ]);
    }

    public function test_inactive_and_soft_deleted_products_are_hidden(): void
    {
        $this->makeProduct(['public_id' => '1']);
        Product::factory()->create(['public_id' => '2', 'is_active' => false]);
        Product::factory()->create(['public_id' => '3'])->delete();

        $response = $this->getJson('/api/v1/products')->assertOk();

        $this->assertSame(1, $response->json('total'));
        $this->assertSame(['1'], array_column($response->json('products'), 'id'));

        $this->getJson('/api/v1/products/2')->assertNotFound();
        $this->getJson('/api/v1/products/3')->assertNotFound();
    }

    public function test_category_filter_returns_only_products_of_that_category(): void
    {
        $this->makeProduct(['public_id' => '1']); // category chakra-set, collection chakra-set
        $gong = Category::factory()->create(['slug' => 'gong', 'name' => 'Gong']);
        $inCollectionOnly = Product::factory()->create(['public_id' => '2', 'category_id' => $gong->id]);
        $inCollectionOnly->collections()->attach(Collection::query()->where('slug', 'chakra-set')->firstOrFail());

        $products = $this->getJson('/api/v1/products?category=chakra-set')->assertOk()->json('products');

        $this->assertSame(['1'], array_column($products, 'id'));
        $this->assertSame(['chakra-set'], array_values(array_unique(array_column($products, 'categorySlug'))));
        $this->getJson('/api/v1/products?category=Chakra')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/v1/products?category=all')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/v1/products?collection=chakra-set')->assertOk()->assertJsonPath('total', 2);
    }

    public function test_collection_and_search_filters(): void
    {
        $product = $this->makeProduct(['public_id' => '1', 'name' => 'Moon Bowl']);
        $collection = Collection::factory()->create(['slug' => 'moon']);
        $product->collections()->attach($collection);

        $this->getJson('/api/v1/products?collection=moon')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->getJson('/api/v1/products?search=MOON')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->getJson('/api/v1/products?search=missing')
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_search_treats_like_wildcards_and_backslash_literally(): void
    {
        Product::factory()->create(['public_id' => '1', 'name' => '100% Copper Bowl']);
        Product::factory()->create(['public_id' => '2', 'name' => 'Tingsha_Pair']);
        Product::factory()->create(['public_id' => '3', 'name' => 'Path\Bell']);
        Product::factory()->create(['public_id' => '4', 'name' => 'Plain Gong']);

        $ids = fn (string $term): array => array_column(
            $this->getJson('/api/v1/products?search='.rawurlencode($term))->assertOk()->json('products'),
            'id',
        );

        $this->assertSame(['1'], $ids('%'));
        $this->assertSame(['2'], $ids('_'));
        $this->assertSame(['3'], $ids('\\'));
        $this->assertSame([], $ids('!'));
        $this->assertSame(['1'], $ids('0% c'));
    }

    public function test_price_and_rating_filters_are_inclusive(): void
    {
        Product::factory()->create(['public_id' => '1', 'price' => 10.00, 'rating' => 3.0]);
        Product::factory()->create(['public_id' => '2', 'price' => 20.00, 'rating' => 4.5]);
        Product::factory()->create(['public_id' => '3', 'price' => 30.00, 'rating' => 5.0]);

        $this->getJson('/api/v1/products?minPrice=20&maxPrice=30')
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->getJson('/api/v1/products?minRating=4.5')
            ->assertOk()
            ->assertJsonPath('total', 2);
    }

    public function test_in_stock_only_excludes_low_and_out_of_stock(): void
    {
        Product::factory()->create(['public_id' => '1', 'stock_quantity' => 10]);
        Product::factory()->lowStock()->create(['public_id' => '2']);
        Product::factory()->outOfStock()->create(['public_id' => '3']);

        $response = $this->getJson('/api/v1/products?inStockOnly=true')->assertOk();

        $this->assertSame(['1'], array_column($response->json('products'), 'id'));

        $this->getJson('/api/v1/products?inStockOnly=1')
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    public function test_ids_filter_preserves_the_requested_order_and_ignores_unknown_ids(): void
    {
        foreach (['1', '2', '3'] as $id) {
            Product::factory()->create(['public_id' => $id]);
        }

        $response = $this->getJson('/api/v1/products?ids=3,1,999,2')->assertOk();

        $this->assertSame(['3', '1', '2'], array_column($response->json('products'), 'id'));
        $this->assertSame(3, $response->json('total'));
    }

    public function test_limit_caps_the_list_but_not_the_total(): void
    {
        foreach (range(1, 5) as $index) {
            Product::factory()->create(['public_id' => (string) $index, 'sort_order' => $index]);
        }

        $response = $this->getJson('/api/v1/products?limit=2')->assertOk();

        $this->assertCount(2, $response->json('products'));
        $this->assertSame(5, $response->json('total'));
    }

    public function test_sorting_variants(): void
    {
        Product::factory()->create([
            'public_id' => '1', 'price' => 20, 'rating' => 4.0, 'sort_order' => 2,
            'is_new_arrival' => false, 'is_bestseller' => false,
        ]);
        Product::factory()->create([
            'public_id' => '2', 'price' => 10, 'rating' => 5.0, 'sort_order' => 1,
            'is_new_arrival' => true, 'is_bestseller' => true,
        ]);
        Product::factory()->create([
            'public_id' => '3', 'price' => 30, 'rating' => 3.0, 'sort_order' => 3,
            'is_new_arrival' => false, 'is_bestseller' => false,
        ]);

        $ids = fn (string $sort): array => array_column(
            $this->getJson('/api/v1/products?sort='.$sort)->assertOk()->json('products'),
            'id',
        );

        $this->assertSame(['2', '1', '3'], $ids('featured'));
        $this->assertSame(['2', '1', '3'], $ids('newest'));
        $this->assertSame(['2', '1', '3'], $ids('bestseller'));
        $this->assertSame(['2', '1', '3'], $ids('price_asc'));
        $this->assertSame(['3', '1', '2'], $ids('price_desc'));
        $this->assertSame(['2', '1', '3'], $ids('rating'));
    }

    public function test_featured_bestsellers_and_new_arrivals_default_to_four(): void
    {
        foreach (range(1, 6) as $index) {
            Product::factory()->create([
                'public_id' => (string) $index,
                'sort_order' => $index,
                'is_bestseller' => $index === 5,
                'is_new_arrival' => $index === 6,
            ]);
        }

        $this->assertCount(4, $this->getJson('/api/v1/products/featured')->assertOk()->json('products'));

        $this->getJson('/api/v1/products/bestsellers')
            ->assertOk()
            ->assertJsonPath('products.0.id', '5');

        $this->getJson('/api/v1/products/new-arrivals')
            ->assertOk()
            ->assertJsonPath('products.0.id', '6');

        $this->assertCount(2, $this->getJson('/api/v1/products/featured?limit=2')->assertOk()->json('products'));
    }

    public function test_bestsellers_falls_back_to_the_natural_order_when_empty(): void
    {
        foreach (range(1, 3) as $index) {
            Product::factory()->create([
                'public_id' => (string) $index,
                'sort_order' => $index,
                'is_bestseller' => false,
                'is_new_arrival' => false,
            ]);
        }

        $this->getJson('/api/v1/products/bestsellers')
            ->assertOk()
            ->assertJsonPath('products.0.id', '1');
    }

    public function test_related_products_exclude_the_current_one_and_fill_up_to_the_limit(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['public_id' => '1', 'category_id' => $category->id, 'sort_order' => 1]);
        Product::factory()->create(['public_id' => '2', 'category_id' => $category->id, 'sort_order' => 2]);
        Product::factory()->create(['public_id' => '3', 'sort_order' => 3]);
        Product::factory()->create(['public_id' => '4', 'sort_order' => 4]);

        $ids = array_column(
            $this->getJson('/api/v1/products/1/related?limit=3')->assertOk()->json('products'),
            'id',
        );

        $this->assertCount(3, $ids);
        $this->assertNotContains('1', $ids);
        $this->assertSame(['2', '3'], array_slice($ids, 0, 2));
    }

    public function test_related_unknown_product_returns_the_contract_404_body(): void
    {
        $this->getJson('/api/v1/products/nope/related')
            ->assertNotFound()
            ->assertExactJson([
                'products' => [],
                'message' => 'Product not found.',
                'source' => 'LARAVEL_API',
            ]);
    }

    public function test_cors_preflight_allows_the_frontend_headers(): void
    {
        $response = $this->call('OPTIONS', '/api/v1/products', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'Content-Type, Idempotency-Key',
        ]);

        $response->assertNoContent();
        $response->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
        $this->assertStringContainsString('idempotency-key', strtolower((string) $response->headers->get('Access-Control-Allow-Headers')));
    }

    public function test_the_api_limiter_returns_a_json_429(): void
    {
        Product::factory()->create();

        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/v1/products')->assertOk();
        }

        $this->getJson('/api/v1/products')
            ->assertStatus(429)
            ->assertJsonPath('source', 'LARAVEL_API')
            ->assertJsonPath('message', 'Too many requests. Please try again later.');
    }
}
