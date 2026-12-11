<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Collections\Pages\CreateCollection;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminCatalogCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
    }

    public function test_catalog_pages_load(): void
    {
        $this->get('/admin/categories')->assertOk()->assertSee('css/admin.css', false);
        $this->get('/admin/collections')->assertOk();
        $this->get('/admin/products')->assertOk();

        $product = Product::factory()->create();

        $this->get("/admin/products/{$product->getRouteKey()}/edit")->assertOk();
    }

    public function test_category_can_be_created_through_the_resource(): void
    {
        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Gongs',
                'slug' => 'gongs',
                'description' => 'Hand-hammered Himalayan gongs.',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('categories', [
            'slug' => 'gongs',
            'name' => 'Gongs',
            'is_active' => true,
        ]);
    }

    public function test_no_more_than_five_categories_can_be_featured(): void
    {
        Category::factory()->count(Category::MAX_FEATURED)->create(['is_featured' => true]);

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Gongs', 'slug' => 'gongs', 'is_featured' => true])
            ->call('create')
            ->assertHasFormErrors(['is_featured']);

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Gongs', 'slug' => 'gongs', 'is_featured' => false])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_collection_can_be_created_with_products(): void
    {
        $product = Product::factory()->create();

        Livewire::test(CreateCollection::class)
            ->fillForm([
                'name' => 'Featured Gongs',
                'slug' => 'featured-gongs',
                'is_featured' => true,
                'is_active' => true,
                'products' => [$product->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $collection = Collection::where('slug', 'featured-gongs')->firstOrFail();
        $collection->load('products');

        $this->assertTrue($collection->is_featured);
        $this->assertTrue($collection->products->contains($product));
    }

    public function test_product_can_be_created_with_children_and_images(): void
    {
        Storage::fake('public');

        $category = Category::factory()->create();
        $collection = Collection::factory()->create();

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Antique Singing Bowl',
                'slug' => 'antique-singing-bowl',
                'public_id' => '1234567890',
                'category_id' => $category->id,
                'price' => 249.99,
                'price_npr' => 33750,
                'compare_at_price' => 320,
                'compare_at_price_npr' => 43200,
                'stock_quantity' => 4,
                'is_active' => true,
                'collections' => [$collection->id],
                'images' => [
                    [
                        'path' => [UploadedFile::fake()->image('front.jpg')],
                        'alt_text' => 'Front',
                    ],
                    [
                        'path' => [UploadedFile::fake()->image('side.jpg')],
                        'alt_text' => 'Side',
                    ],
                ],
                'colors' => [
                    ['name' => 'Antique Bronze', 'hex' => '#A87C4F'],
                ],
                'sizes' => [
                    ['label' => 'Medium (7 inch)'],
                ],
                'specifications' => [
                    ['label' => 'Origin', 'value' => 'Kathmandu, Nepal'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('public_id', '1234567890')->firstOrFail();
        $product->load(['category', 'collections', 'images', 'colors', 'sizes', 'specifications']);

        $this->assertTrue($product->category->is($category));
        $this->assertTrue($product->collections->contains($collection));
        $this->assertCount(2, $product->images);
        $this->assertSame('Front', $product->images->firstWhere('alt_text', 'Front')->alt_text);
        $this->assertSame([1, 2], $product->images->pluck('sort_order')->sort()->values()->all());
        $this->assertCount(1, $product->colors);
        $this->assertCount(1, $product->sizes);
        $this->assertCount(1, $product->specifications);
        $this->assertSame('33750.00', $product->price_npr);
        $this->assertCount(2, Storage::disk('public')->files('catalog'));
    }

    public function test_duplicate_repeater_values_show_a_validation_error(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Two Bronze Bowls',
                'slug' => 'two-bronze-bowls',
                'public_id' => '5555555555',
                'category_id' => Category::factory()->create()->id,
                'price' => 100,
                'stock_quantity' => 2,
                'is_active' => true,
                'colors' => [
                    ['name' => 'Bronze', 'hex' => '#A87C4F'],
                    ['name' => 'Bronze', 'hex' => '#A87C4F'],
                ],
                'sizes' => [
                    ['label' => 'Medium'],
                    ['label' => 'Medium'],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['colors.0.name', 'colors.1.name', 'sizes.0.label', 'sizes.1.label']);
    }

    public function test_repeater_rows_can_be_reordered_and_deleted(): void
    {
        // Inactive: an active product would also need an image to save.
        $product = Product::factory()->create(['is_active' => false]);

        $first = $product->colors()->create([
            'name' => 'Bronze',
            'hex' => '#A87C4F',
            'sort_order' => 1,
        ]);
        $second = $product->colors()->create([
            'name' => 'Gold',
            'hex' => '#D4AF37',
            'sort_order' => 2,
        ]);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->set('data.colors', [
                "record-{$second->id}" => ['name' => 'Gold', 'hex' => '#D4AF37'],
                "record-{$first->id}" => ['name' => 'Bronze', 'hex' => '#A87C4F'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, $second->fresh()->sort_order);
        $this->assertSame(2, $first->fresh()->sort_order);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->set('data.colors', [
                "record-{$second->id}" => ['name' => 'Gold', 'hex' => '#D4AF37'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseMissing('product_colors', ['id' => $first->id]);
        $this->assertDatabaseHas('product_colors', ['id' => $second->id]);
    }

    public function test_product_can_be_duplicated_with_its_children(): void
    {
        $category = Category::factory()->create();
        $collection = Collection::factory()->create();

        $product = Product::factory()->for($category)->create([
            'name' => 'Moon Bowl',
            'slug' => 'moon-bowl',
            'public_id' => '9876543210',
            'is_active' => true,
            'rating' => 4.8,
            'review_count' => 12,
            'sort_order' => 4,
        ]);

        $product->images()->create(['path' => 'catalog/moon.jpg', 'alt_text' => 'Moon', 'sort_order' => 1]);
        $product->colors()->create(['name' => 'Silver', 'hex' => '#C0C0C0', 'sort_order' => 1]);
        $product->sizes()->create(['label' => 'Large', 'sort_order' => 1]);
        $product->specifications()->create(['label' => 'Origin', 'value' => 'Nepal', 'sort_order' => 1]);
        $product->collections()->attach($collection);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->callAction('replicate')
            ->assertHasNoActionErrors();

        $copy = Product::where('name', 'Moon Bowl (Copy)')->firstOrFail();
        $copy->load(['images', 'colors', 'sizes', 'specifications', 'collections']);

        $this->assertFalse($copy->is_active);
        $this->assertNotSame($product->slug, $copy->slug);
        $this->assertNotSame($product->public_id, $copy->public_id);
        $this->assertEquals(0, $copy->rating);
        $this->assertSame(0, $copy->review_count);
        $this->assertSame(5, $copy->sort_order);
        $this->assertCount(1, $copy->images);
        $this->assertSame($product->images()->first()->path, $copy->images->first()->path);
        $this->assertCount(1, $copy->colors);
        $this->assertCount(1, $copy->sizes);
        $this->assertCount(1, $copy->specifications);
        $this->assertTrue($copy->collections->contains($collection));
    }

    public function test_marketplace_reference_columns_are_gone(): void
    {
        foreach ([
            'categories' => ['etsy_count'],
            'collections' => ['etsy_count'],
            'products' => ['etsy_listing_id', 'etsy_url'],
            'store_settings' => ['etsy_shop_name', 'etsy_url', 'etsy_shop_url', 'metric_on_etsy_since'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column}");
            }
        }
    }

    public function test_new_products_get_the_next_sequential_public_id(): void
    {
        Product::factory()->create(['public_id' => 'kh-00041']);

        $this->assertSame('kh-00042', Product::nextPublicId());
    }
}
