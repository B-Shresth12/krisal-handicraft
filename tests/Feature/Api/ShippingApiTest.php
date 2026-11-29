<?php

namespace Tests\Feature\Api;

use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShippingApiTest extends TestCase
{
    use RefreshDatabase;

    private ShippingZone $worldwide;

    protected function setUp(): void
    {
        parent::setUp();

        $this->worldwide = ShippingZone::factory()->worldwide()->create(['sort_order' => 1]);

        ShippingMethod::factory()->create([
            'shipping_zone_id' => $this->worldwide->id,
            'code' => 'standard',
            'name' => 'Standard Worldwide Courier',
            'delivery_time' => '5-9 Business Days',
            'price' => 15,
            'price_npr' => null,
            'free_threshold' => 100,
            'sort_order' => 1,
        ]);

        ShippingMethod::factory()->create([
            'shipping_zone_id' => $this->worldwide->id,
            'code' => 'express',
            'name' => 'DHL Express Priority Air',
            'delivery_time' => '3-5 Business Days',
            'price' => 35,
            'free_threshold' => 500,
            'sort_order' => 2,
        ]);
    }

    public function test_worldwide_methods_are_returned_without_a_country(): void
    {
        $response = $this->getJson('/api/v1/shipping/methods')->assertOk();

        $response->assertJsonPath('source', 'LARAVEL_API');

        $methods = $response->json('methods');

        $this->assertCount(2, $methods);
        $this->assertSame(
            ['id', 'name', 'deliveryTime', 'price', 'freeThreshold', 'priceNpr', 'freeThresholdNpr'],
            array_keys($methods[0]),
        );
        $this->assertSame('standard', $methods[0]['id']);
        $this->assertSame(15, $methods[0]['price']);
        $this->assertSame(100, $methods[0]['freeThreshold']);
        $this->assertSame(2025, $methods[0]['priceNpr']);
        $this->assertSame(13500, $methods[0]['freeThresholdNpr']);
    }

    public function test_a_country_name_or_iso_code_resolves_the_same_zone(): void
    {
        $byName = $this->getJson('/api/v1/shipping/methods?country=Nepal')->assertOk();
        $byCode = $this->getJson('/api/v1/shipping/methods?country=NP')->assertOk();

        $this->assertSame($byName->json('methods'), $byCode->json('methods'));
        $this->assertCount(2, $byName->json('methods'));
    }

    public function test_a_country_specific_zone_overrides_the_worldwide_fallback(): void
    {
        $nepal = ShippingZone::factory()->create([
            'name' => 'Nepal',
            'countries' => ['NP'],
            'sort_order' => 2,
        ]);

        ShippingMethod::factory()->create([
            'shipping_zone_id' => $nepal->id,
            'code' => 'local',
            'name' => 'Kathmandu Valley Delivery',
            'price' => 5,
            'free_threshold' => null,
            'price_npr' => 700,
        ]);

        $this->getJson('/api/v1/shipping/methods?country=Nepal')
            ->assertOk()
            ->assertJsonPath('methods.0.id', 'local')
            ->assertJsonPath('methods.0.priceNpr', 700)
            ->assertJsonMissingPath('methods.0.freeThreshold');

        $this->getJson('/api/v1/shipping/methods?country=United States')
            ->assertOk()
            ->assertJsonPath('methods.0.id', 'standard');
    }

    public function test_an_unknown_country_returns_422(): void
    {
        $response = $this->getJson('/api/v1/shipping/methods?country=Atlantis')->assertStatus(422);

        $response->assertJsonPath('source', 'LARAVEL_API');
        $response->assertJsonStructure(['message', 'errors' => ['country'], 'source']);
    }

    public function test_inactive_methods_are_hidden(): void
    {
        ShippingMethod::factory()->create([
            'shipping_zone_id' => $this->worldwide->id,
            'code' => 'disabled',
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/shipping/methods')->assertOk();

        $this->assertNotContains('disabled', array_column($response->json('methods'), 'id'));
    }
}
