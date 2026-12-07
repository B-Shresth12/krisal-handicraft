<?php

namespace Tests\Feature;

use App\Filament\Pages\StoreSettings;
use App\Filament\Support\MoneyFields;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\CurrencyConverter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class CurrencyTest extends TestCase
{
    use RefreshDatabase;

    private CurrencyConverter $converter;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->converter = app(CurrencyConverter::class);
    }

    public function test_default_rate_is_created_once_at_135(): void
    {
        $this->assertSame(135, (int) $this->converter->rate());

        $setting = StoreSetting::current();

        $this->assertEquals(135, (float) $setting->usd_to_npr_rate);
        $this->assertSame(1, StoreSetting::query()->count());
        $this->assertSame($setting->id, StoreSetting::current()->id);
    }

    public function test_saving_the_rate_invalidates_the_cached_rate(): void
    {
        $this->assertSame(135, (int) $this->converter->rate());

        StoreSetting::current()->update(['usd_to_npr_rate' => 150]);

        $this->assertSame(150, (int) $this->converter->rate());
    }

    public function test_the_rate_lookup_hits_the_cache_store_at_most_once_per_request(): void
    {
        Cache::spy();
        Cache::shouldReceive('rememberForever')
            ->once()
            ->andReturn('135');

        $converter = app(CurrencyConverter::class);

        $this->assertSame(135.0, $converter->rate());
        $this->assertSame(135.0, $converter->rate());
        $this->assertSame(135.0, $converter->rate());
    }

    public function test_the_converter_is_a_singleton(): void
    {
        $this->assertSame(
            app(CurrencyConverter::class),
            app(CurrencyConverter::class),
        );
    }

    public function test_usd_to_npr_rounds_to_whole_rupees_half_up(): void
    {
        $this->assertSame(13500, $this->converter->usdToNpr(100));
        $this->assertSame(1350, $this->converter->usdToNpr('10.00'));
        // 1.50 * 135 = 202.5, which rounds up to 203.
        $this->assertSame(203, $this->converter->usdToNpr(1.5));
        $this->assertSame(1, $this->converter->usdToNpr(0.01));
        $this->assertNull($this->converter->usdToNpr(null));
        $this->assertNull($this->converter->usdToNpr(''));
    }

    public function test_npr_to_usd_rounds_to_two_decimals(): void
    {
        $this->assertSame(1.0, $this->converter->nprToUsd(135));
        $this->assertSame(2.0, $this->converter->nprToUsd(270));
        $this->assertSame(0.01, $this->converter->nprToUsd(1));
        $this->assertNull($this->converter->nprToUsd(null));
    }

    public function test_effective_npr_price_is_converted_when_no_override_exists(): void
    {
        $product = Product::factory()->create([
            'price' => 100,
            'price_npr' => null,
        ]);

        $this->assertFalse($product->hasPriceNprOverride());
        $this->assertSame(13500, $product->effective_price_npr);
    }

    public function test_effective_npr_price_uses_the_override_when_present(): void
    {
        $product = Product::factory()->create([
            'price' => 100,
            'price_npr' => 14000,
        ]);

        $this->assertTrue($product->hasPriceNprOverride());
        $this->assertSame(14000, $product->effective_price_npr);
    }

    public function test_effective_npr_price_follows_rate_changes_for_auto_values(): void
    {
        $product = Product::factory()->create([
            'price' => 100,
            'price_npr' => null,
        ]);

        $this->assertSame(13500, $product->effective_price_npr);

        StoreSetting::current()->update(['usd_to_npr_rate' => 150]);

        $this->assertSame(15000, $product->fresh()->effective_price_npr);
    }

    public function test_effective_compare_at_npr_handles_missing_and_overrides(): void
    {
        $withoutCompare = Product::factory()->create([
            'price' => 100,
            'compare_at_price' => null,
            'compare_at_price_npr' => null,
        ]);

        $this->assertNull($withoutCompare->effective_compare_at_price_npr);

        $auto = Product::factory()->create([
            'price' => 100,
            'compare_at_price' => 120,
            'compare_at_price_npr' => null,
        ]);

        $this->assertFalse($auto->hasCompareAtPriceNprOverride());
        $this->assertSame(16200, $auto->effective_compare_at_price_npr);

        $manual = Product::factory()->create([
            'price' => 100,
            'compare_at_price' => 120,
            'compare_at_price_npr' => 17000,
        ]);

        $this->assertTrue($manual->hasCompareAtPriceNprOverride());
        $this->assertSame(17000, $manual->effective_compare_at_price_npr);
    }

    public function test_active_staff_can_update_the_rate_from_the_settings_page(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        Livewire::test(StoreSettings::class)
            ->assertFormSet(['usd_to_npr_rate' => '135'])
            ->fillForm(['brand_name' => 'Krisal Handicraft', 'usd_to_npr_rate' => 160])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(160, (float) StoreSetting::current()->usd_to_npr_rate);
        $this->assertSame(160, (int) $this->converter->rate());
    }

    public function test_the_rate_must_be_greater_than_zero(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        Livewire::test(StoreSettings::class)
            ->fillForm(['usd_to_npr_rate' => 0])
            ->call('save')
            ->assertHasFormErrors(['usd_to_npr_rate']);
    }

    public function test_the_rate_must_be_within_the_sensible_range(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        Livewire::test(StoreSettings::class)
            ->fillForm(['usd_to_npr_rate' => 1001])
            ->call('save')
            ->assertHasFormErrors(['usd_to_npr_rate']);
    }

    public function test_a_rate_change_over_twenty_percent_requires_confirmation(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true]));

        Livewire::test(StoreSettings::class)
            ->fillForm(['usd_to_npr_rate' => 200])
            ->call('save')
            ->assertHasFormErrors(['rate_confirmation']);

        $this->assertEquals(135, (float) StoreSetting::current()->usd_to_npr_rate);

        Livewire::test(StoreSettings::class)
            ->fillForm(['brand_name' => 'Krisal Handicraft', 'usd_to_npr_rate' => 200, 'rate_confirmation' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(200, (float) StoreSetting::current()->usd_to_npr_rate);
    }

    public function test_every_rate_change_is_logged(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user);

        Log::spy();
        Log::shouldReceive('info')
            ->once()
            ->with('Store USD to NPR rate changed', Mockery::on(
                fn (array $context): bool => $context['user_id'] === $user->id
                    && $context['old'] === 135.0
                    && $context['new'] === 140.0,
            ));

        Livewire::test(StoreSettings::class)
            ->fillForm(['brand_name' => 'Krisal Handicraft', 'usd_to_npr_rate' => 140])
            ->call('save')
            ->assertHasNoFormErrors();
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

    public function test_npr_override_drift_warning_triggers_above_five_percent(): void
    {
        // 902.99 USD = 121,904 NPR at 135 (KH-23 example).
        $this->assertStringContainsString('+23%', (string) MoneyFields::driftWarning(902.99, 150000));
        $this->assertNull(MoneyFields::driftWarning(902.99, 125000));
        $this->assertNull(MoneyFields::driftWarning(902.99, null));
        $this->assertNull(MoneyFields::driftWarning(-5, 1000));
    }
}
