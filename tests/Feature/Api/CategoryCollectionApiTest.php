<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CategoryCollectionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_featured_filter_returns_only_featured_categories(): void
    {
        $bowls = Category::factory()->create(['slug' => 'bowls', 'is_featured' => true]);
        Product::factory()->for($bowls)->create(['is_active' => true]);
        $empty = Category::factory()->create(['slug' => 'karma', 'is_featured' => true]);
        Product::factory()->for($empty)->create(['is_active' => false]);
        Category::factory()->create(['slug' => 'gongs']);
        Category::factory()->create(['slug' => 'hidden', 'is_featured' => true, 'is_active' => false]);

        $this->getJson('/api/v1/categories')->assertOk()->assertJsonCount(4, 'categories');

        $featured = $this->getJson('/api/v1/categories?featured=1')->assertOk();

        $this->assertSame(['all', 'bowls'], array_column($featured->json('categories'), 'slug'));
    }

    public function test_categories_start_with_the_all_pseudo_category(): void
    {
        Category::factory()->create([
            'name' => 'Chakra Sets',
            'slug' => 'chakra-set',
            'description' => 'Chakra bowls',
            'sort_order' => 1,
        ]);
        Category::factory()->create([
            'name' => 'Gongs',
            'slug' => 'gongs',
            'description' => null,
            'sort_order' => 2,
        ]);
        Category::factory()->create(['slug' => 'hidden', 'is_active' => false]);

        $response = $this->getJson('/api/v1/categories')->assertOk();

        $response->assertJsonPath('source', 'LARAVEL_API');
        $response->assertJsonPath('categories.0', [
            'id' => 'all',
            'name' => 'All Offerings',
            'slug' => 'all',
        ]);

        $categories = $response->json('categories');

        $this->assertCount(3, $categories);
        $this->assertSame(['id', 'name', 'slug', 'description'], array_keys($categories[1]));
        $this->assertSame('chakra-set', $categories[1]['id']);
        $this->assertSame(['id', 'name', 'slug'], array_keys($categories[2]));
    }

    public function test_a_category_is_reachable_by_slug_and_all_is_supported(): void
    {
        Category::factory()->create(['name' => 'Chakra Sets', 'slug' => 'chakra-set']);

        $this->getJson('/api/v1/categories/chakra-set')
            ->assertOk()
            ->assertJsonPath('category.id', 'chakra-set');

        $this->getJson('/api/v1/categories/all')
            ->assertOk()
            ->assertJsonPath('category.name', 'All Offerings');
    }

    public function test_unknown_category_returns_the_contract_404_body(): void
    {
        $this->getJson('/api/v1/categories/nope')
            ->assertNotFound()
            ->assertExactJson([
                'category' => null,
                'message' => 'Category not found.',
                'source' => 'LARAVEL_API',
            ]);
    }

    public function test_collections_report_active_item_count_and_image_fallback(): void
    {
        $collection = Collection::factory()->create([
            'slug' => 'chakra-set',
            'name' => 'Chakra Sets',
            'description' => 'Tuned sets',
            'image_path' => null,
            'sort_order' => 1,
        ]);

        $product = Product::factory()->create(['sort_order' => 1]);
        $product->images()->createMany([
            ['path' => 'catalog/second.jpg', 'sort_order' => 1],
            ['path' => 'catalog/first.jpg', 'sort_order' => 0],
        ]);
        $collection->products()->attach($product);
        $collection->products()->attach(Product::factory()->create(['is_active' => false]));

        $response = $this->getJson('/api/v1/collections')->assertOk();

        $response->assertJsonPath('collections.0.id', 'chakra-set');
        $response->assertJsonPath('collections.0.itemCount', 1);
        $response->assertJsonPath('collections.0.image', Storage::disk('public')->url('catalog/first.jpg'));

        $this->assertSame(
            ['id', 'slug', 'name', 'description', 'image', 'itemCount'],
            array_keys($response->json('collections.0')),
        );
    }

    public function test_collection_uses_its_own_image_and_orders_by_sort_order(): void
    {
        Collection::factory()->create(['slug' => 'second', 'sort_order' => 2]);
        Collection::factory()->create([
            'slug' => 'first',
            'sort_order' => 1,
            'image_path' => 'collections/own.jpg',
            'is_featured' => true,
        ]);

        $response = $this->getJson('/api/v1/collections')->assertOk();

        $response->assertJsonPath('collections.0.slug', 'first');
        $response->assertJsonPath('collections.0.image', Storage::disk('public')->url('collections/own.jpg'));

        $featured = $this->getJson('/api/v1/collections?featured=1')->assertOk();

        $this->assertCount(1, $featured->json('collections'));
        $featured->assertJsonPath('collections.0.slug', 'first');
    }

    public function test_empty_collection_renders_an_empty_description_and_image(): void
    {
        Collection::factory()->create([
            'slug' => 'empty',
            'description' => null,
            'image_path' => null,
        ]);

        $response = $this->getJson('/api/v1/collections/empty')->assertOk();

        $response->assertJsonPath('collection.description', '');
        $response->assertJsonPath('collection.image', '');
        $response->assertJsonPath('collection.itemCount', 0);
    }

    public function test_unknown_collection_returns_the_contract_404_body(): void
    {
        $this->getJson('/api/v1/collections/nope')
            ->assertNotFound()
            ->assertExactJson([
                'collection' => null,
                'message' => 'Collection not found.',
                'source' => 'LARAVEL_API',
            ]);
    }
}
