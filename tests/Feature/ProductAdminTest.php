<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProductAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->admin);

        $this->category = Category::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function productState(array $overrides = []): array
    {
        return [
            'name' => 'Test Singing Bowl',
            'slug' => 'test-singing-bowl',
            'public_id' => '1122334455',
            'category_id' => $this->category->id,
            'price' => 100,
            'price_npr' => 13500,
            'compare_at_price' => null,
            'compare_at_price_npr' => null,
            'stock_quantity' => 5,
            // Inactive so these pricing tests need no image upload.
            'is_active' => false,
            ...$overrides,
        ];
    }

    public function test_usd_price_is_required(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState(['price' => null]))
            ->call('create')
            ->assertHasFormErrors(['price']);
    }

    public function test_compare_at_price_must_be_greater_than_price_in_usd(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState([
                'price' => 100,
                'compare_at_price' => 90,
            ]))
            ->call('create')
            ->assertHasFormErrors(['compare_at_price']);
    }

    public function test_compare_at_price_must_be_greater_than_price_in_npr(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState([
                'price' => 100,
                'price_npr' => 13000,
                'compare_at_price' => 120,
                'compare_at_price_npr' => 12500,
            ]))
            ->call('create')
            ->assertHasFormErrors(['compare_at_price_npr']);
    }

    public function test_compare_at_price_in_npr_is_validated_even_when_the_override_is_blank(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState([
                'price' => 100,
                'price_npr' => 9000,
                'compare_at_price' => 60,
                'compare_at_price_npr' => null,
            ]))
            ->call('create')
            ->assertHasFormErrors(['compare_at_price_npr']);
    }

    public function test_compare_at_price_in_npr_passes_when_it_is_higher_than_the_price(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState([
                'price' => 60,
                'price_npr' => 9000,
                'compare_at_price' => 80,
                'compare_at_price_npr' => 10800,
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('10800.00', Product::where('public_id', '1122334455')->firstOrFail()->compare_at_price_npr);
    }

    public function test_npr_price_is_required_and_never_converted(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState(['price_npr' => null]))
            ->call('create')
            ->assertHasFormErrors(['price_npr' => 'required'])
            ->assertSee('Please enter the price in NPR.');

        $this->assertDatabaseMissing('products', ['public_id' => '1122334455']);
    }

    public function test_compare_at_price_needs_both_currencies(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState(['compare_at_price' => 120]))
            ->call('create')
            ->assertHasFormErrors(['compare_at_price_npr' => 'required']);

        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState(['compare_at_price_npr' => 16000]))
            ->call('create')
            ->assertHasFormErrors(['compare_at_price' => 'required']);
    }

    public function test_active_product_requires_an_image(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState(['is_active' => true]))
            ->call('create')
            ->assertHasFormErrors(['images' => 'min']);

        $this->assertDatabaseMissing('products', ['public_id' => '1122334455']);
    }

    public function test_npr_override_is_whole_rupees_only(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState(['price_npr' => 9000.5]))
            ->call('create')
            ->assertHasFormErrors(['price_npr']);
    }

    public function test_slug_is_generated_from_the_name_until_it_is_manually_edited(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Moon Light Bowl'])
            ->assertFormSet(['slug' => 'moon-light-bowl'])
            ->fillForm(['slug' => 'my-custom-bowl'])
            ->fillForm(['name' => 'A Completely Different Name'])
            ->assertFormSet(['slug' => 'my-custom-bowl']);
    }

    public function test_npr_override_must_be_greater_than_zero(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState(['price_npr' => 0]))
            ->call('create')
            ->assertHasFormErrors(['price_npr']);
    }

    public function test_valid_dual_currency_product_is_saved(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm($this->productState([
                'price' => 100,
                'price_npr' => 14000,
                'compare_at_price' => 120,
                'compare_at_price_npr' => 16500,
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('public_id', '1122334455')->firstOrFail();
        $product->load('category');

        $this->assertSame('100.00', $product->price);
        $this->assertSame('14000.00', $product->price_npr);
        $this->assertSame('16500.00', $product->compare_at_price_npr);
        $this->assertTrue($product->category->is($this->category));
    }

    public function test_stock_status_filter_uses_the_configured_threshold(): void
    {
        config(['shop.low_stock_threshold' => 2]);

        $out = Product::factory()->for($this->category)->create(['stock_quantity' => 0]);
        $low = Product::factory()->for($this->category)->create(['stock_quantity' => 2]);
        $in = Product::factory()->for($this->category)->create(['stock_quantity' => 3]);

        Livewire::test(ListProducts::class)
            ->filterTable('stock_status', 'in_stock')
            ->loadTable()
            ->assertCanSeeTableRecords([$in])
            ->assertCanNotSeeTableRecords([$out, $low]);

        Livewire::test(ListProducts::class)
            ->filterTable('stock_status', 'low_stock')
            ->loadTable()
            ->assertCanSeeTableRecords([$low])
            ->assertCanNotSeeTableRecords([$out, $in]);

        Livewire::test(ListProducts::class)
            ->filterTable('stock_status', 'out_of_stock')
            ->loadTable()
            ->assertCanSeeTableRecords([$out])
            ->assertCanNotSeeTableRecords([$low, $in]);
    }

    public function test_reordering_the_products_table_persists_sort_order(): void
    {
        $first = Product::factory()->for($this->category)->create(['sort_order' => 1]);
        $second = Product::factory()->for($this->category)->create(['sort_order' => 2]);

        Livewire::test(ListProducts::class)
            ->call('reorderTable', [$second->id, $first->id]);

        $this->assertSame(1, $second->fresh()->sort_order);
        $this->assertSame(2, $first->fresh()->sort_order);
    }

    public function test_navigation_badge_counts_only_active_low_and_out_of_stock_products(): void
    {
        config(['shop.low_stock_threshold' => 2]);

        Product::factory()->for($this->category)->create(['stock_quantity' => 0]);
        Product::factory()->for($this->category)->create(['stock_quantity' => 1]);
        Product::factory()->for($this->category)->create(['stock_quantity' => 2]);
        Product::factory()->for($this->category)->create(['stock_quantity' => 3]);
        Product::factory()->for($this->category)->create(['stock_quantity' => 5]);
        Product::factory()->for($this->category)->create(['stock_quantity' => 0, 'is_active' => false]);

        $this->assertSame('3', ProductResource::getNavigationBadge());
        $this->assertSame('warning', ProductResource::getNavigationBadgeColor());
    }

    public function test_catalog_seeder_creates_expected_counts_with_npr_prices(): void
    {
        Storage::fake('public');

        // The shared test category would otherwise be counted alongside the
        // eight categories the seeder creates.
        $this->category->delete();

        $this->seed(CatalogSeeder::class);

        $threshold = (int) config('shop.low_stock_threshold', 2);

        $this->assertSame(8, Category::query()->count());
        $this->assertSame(17, Collection::query()->count());
        $this->assertSame(41, Product::query()->count());

        $this->assertSame(38, Product::query()->where('stock_quantity', '>', $threshold)->count());
        $this->assertSame(3, Product::query()
            ->where('stock_quantity', '>', 0)
            ->where('stock_quantity', '<=', $threshold)
            ->count());
        $this->assertSame(0, Product::query()->where('stock_quantity', '<=', 0)->count());

        // Sample NPR prices are seeded for every product (and every compare-at price).
        $this->assertSame(41, Product::query()->whereNotNull('price_npr')->count());
        $this->assertSame(
            Product::query()->whereNotNull('compare_at_price')->count(),
            Product::query()->whereNotNull('compare_at_price_npr')->count(),
        );
    }
}
