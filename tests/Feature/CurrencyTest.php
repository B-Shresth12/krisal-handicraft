<?php

namespace Tests\Feature;

use App\Filament\Pages\StoreSettings;
use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\OrderPricingService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * USD and NPR prices are both entered by the admin; nothing is converted.
 */
class CurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function product(string $id, float $usd, int $npr): Product
    {
        return Product::factory()->create([
            'public_id' => $id,
            'price' => $usd,
            'price_npr' => $npr,
            'compare_at_price' => null,
            'stock_quantity' => 10,
            'is_active' => true,
            'category_id' => Category::factory(),
        ]);
    }

    public function test_the_api_serves_the_stored_npr_price_without_converting(): void
    {
        // Deliberately not 100 x any rate.
        $this->product('kh-00001', 100, 12345);

        $this->getJson('/api/v1/products/kh-00001', ['CF-IPCountry' => 'NP'])
            ->assertOk()
            ->assertJsonPath('product.price', 12345)
            ->assertJsonPath('product.currency', 'NPR');
    }

    public function test_quote_npr_totals_use_the_stored_npr_prices(): void
    {
        $this->product('kh-00001', 100, 12345);

        $quote = app(OrderPricingService::class)->quote(['items' => [
            ['lineId' => 'a', 'productId' => 'kh-00001', 'color' => '', 'size' => '', 'quantity' => 2, 'addedAt' => 1],
        ]]);

        $this->assertSame(200.0, $quote['totals']['subtotal']);
        $this->assertSame(24690, $quote['totalsNpr']['subtotal']);
    }

    public function test_price_filter_and_sort_follow_the_visitors_currency(): void
    {
        // USD and NPR orders disagree on purpose.
        $this->product('kh-cheap-npr', 300, 1000);
        $this->product('kh-dear-npr', 100, 50000);

        $ids = fn (string $query, string $country): array => collect($this->getJson('/api/v1/products?'.$query, ['CF-IPCountry' => $country])->assertOk()->json('products'))
            ->pluck('id')->all();

        // The visitor's country decides the price column; a `currency` query param is ignored.
        $this->assertSame(['kh-dear-npr'], $ids('maxPrice=200&currency=NPR', 'US'));
        $this->assertSame(['kh-cheap-npr'], $ids('maxPrice=2000', 'NP'));
        $this->assertSame(['kh-dear-npr', 'kh-cheap-npr'], $ids('sort=price_asc', 'US'));
        $this->assertSame(['kh-cheap-npr', 'kh-dear-npr'], $ids('sort=price_asc', 'NP'));
    }

    public function test_bootstrap_no_longer_sends_a_rate(): void
    {
        $this->getJson('/api/v1/bootstrap')
            ->assertOk()
            ->assertJsonPath('currency.base', 'USD')
            ->assertJsonMissingPath('currency.usdToNprRate');
    }

    public function test_settings_are_a_single_row(): void
    {
        $setting = StoreSetting::current();

        $this->assertSame(1, StoreSetting::query()->count());
        $this->assertSame($setting->id, StoreSetting::current()->id);
    }

    public function test_the_settings_page_has_no_rate_field(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        Livewire::test(StoreSettings::class)
            ->assertFormFieldDoesNotExist('usd_to_npr_rate');
    }

    public function test_guests_cannot_open_the_settings_page(): void
    {
        $this->get('/admin/store-settings')->assertRedirect('/admin/login');
    }

    public function test_inactive_staff_cannot_open_the_settings_page(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => false]))
            ->get('/admin/store-settings')
            ->assertForbidden();
    }
}
