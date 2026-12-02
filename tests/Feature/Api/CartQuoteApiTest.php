<?php

namespace Tests\Feature\Api;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartQuoteApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        ShippingMethod::factory()->create([
            'shipping_zone_id' => ShippingZone::factory()->worldwide()->create()->id,
            'code' => 'standard',
            'price' => 15,
            'free_threshold' => 100,
        ]);
    }

    public function test_quote_returns_the_exact_contract(): void
    {
        $product = Product::factory()->create(['price' => 902.99, 'stock_quantity' => 5]);
        Coupon::factory()->create(['code' => 'KRISAL10', 'value' => 10]);

        $response = $this->postJson('/api/v1/cart/quote', [
            'items' => [['lineId' => 'abc', 'productId' => $product->public_id, 'color' => '', 'size' => '', 'quantity' => 1, 'addedAt' => 1763400000000]],
            'couponCode' => 'KRISAL10',
            'country' => 'Nepal',
            'total' => 0.01, // ignored
        ])->assertOk();

        $response->assertExactJsonStructure([
            'items' => [['lineId', 'productId', 'color', 'size', 'quantity', 'addedAt', 'product', 'price', 'priceNpr', 'lineTotal', 'lineTotalNpr']],
            'totals' => ['subtotal', 'shipping', 'estimatedTax', 'discount', 'total', 'shippingMethod' => ['id', 'name', 'deliveryTime', 'price', 'freeThreshold']],
            'totalsNpr' => ['subtotal', 'shipping', 'estimatedTax', 'discount', 'total'],
            'coupon' => ['code', 'type', 'value', 'label'],
            'couponError',
            'issues',
            'source',
        ]);

        $response->assertJsonPath('source', 'LARAVEL_API')
            ->assertJsonPath('items.0.lineId', 'abc')
            ->assertJsonPath('items.0.product.id', $product->public_id)
            ->assertJsonPath('totals.total', 812.69)
            ->assertJsonPath('totalsNpr.total', 109714)
            ->assertJsonPath('issues', []);

        $this->assertIsFloat($response->json('totals.subtotal'));
        $this->assertIsInt($response->json('totalsNpr.subtotal'));
    }

    public function test_line_problems_return_200_with_issues(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 1]);

        $this->postJson('/api/v1/cart/quote', [
            'items' => [['lineId' => 'a', 'productId' => $product->public_id, 'quantity' => 4]],
        ])->assertOk()->assertJsonPath('issues.0.code', 'insufficient_stock');
    }

    public function test_a_malformed_body_is_rejected(): void
    {
        $this->postJson('/api/v1/cart/quote', ['items' => []])
            ->assertStatus(422)
            ->assertJsonPath('source', 'LARAVEL_API')
            ->assertJsonStructure(['message', 'errors' => ['items']]);

        $this->postJson('/api/v1/cart/quote', ['items' => [['lineId' => 'a', 'productId' => 'x', 'quantity' => 'two']]])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['items.0.quantity']]);
    }
}
