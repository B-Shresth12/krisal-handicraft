<?php

namespace Tests\Unit;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Services\OrderPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderPricingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $zone = ShippingZone::factory()->worldwide()->create();

        ShippingMethod::factory()->create([
            'shipping_zone_id' => $zone->id,
            'code' => 'standard',
            'name' => 'Standard Worldwide Courier',
            'delivery_time' => '5–9 Business Days',
            'price' => 15,
            'price_npr' => null,
            'free_threshold' => 100,
            'sort_order' => 1,
        ]);
    }

    private function product(array $attributes = []): Product
    {
        return Product::factory()->create(array_merge([
            'public_id' => '4491026831',
            'price' => 902.99,
            'stock_quantity' => 5,
        ], $attributes));
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function quote(array $lines, array $extra = []): array
    {
        return app(OrderPricingService::class)->quote(array_merge(['items' => $lines], $extra));
    }

    private function line(string $productId, int $quantity = 1, string $color = '', string $size = ''): array
    {
        return ['lineId' => "line-{$productId}", 'productId' => $productId, 'color' => $color, 'size' => $size, 'quantity' => $quantity, 'addedAt' => 1763400000000];
    }

    public function test_percent_coupon_matches_the_contract_example(): void
    {
        $this->product();
        Coupon::factory()->create(['code' => 'KRISAL10', 'value' => 10]);

        $quote = $this->quote([$this->line('4491026831')], ['couponCode' => '  krisal10 ']);

        $this->assertSame(902.99, $quote['totals']['subtotal']);
        $this->assertSame(0.0, $quote['totals']['shipping']);
        $this->assertSame(90.3, $quote['totals']['discount']);
        $this->assertSame(812.69, $quote['totals']['total']);
        $this->assertSame(['subtotal' => 121904, 'shipping' => 0, 'estimatedTax' => 0, 'discount' => 12190, 'total' => 109714], $quote['totalsNpr']);
        $this->assertSame(['code' => 'KRISAL10', 'type' => 'percent', 'value' => 10.0, 'label' => 'KRISAL10 (10% Off)'], $quote['coupon']);
        $this->assertNull($quote['couponError']);
        $this->assertSame(1763400000000, $quote['items'][0]['addedAt']);
    }

    public function test_fixed_coupon_uses_usd_value_and_effective_npr_value(): void
    {
        $this->product(['price' => 40]);
        Coupon::factory()->fixed(50)->create(['code' => 'FIFTY']);

        $quote = $this->quote([$this->line('4491026831')], ['couponCode' => 'FIFTY']);

        // Capped at the subtotal in both currencies.
        $this->assertSame(40.0, $quote['totals']['discount']);
        $this->assertSame(5400, $quote['totalsNpr']['discount']);
        $this->assertSame(15.0, $quote['totals']['total']);
        $this->assertSame(2025, $quote['totalsNpr']['total']);
    }

    public function test_invalid_and_ineligible_coupons_return_an_error_and_no_discount(): void
    {
        $this->product(['price' => 50]);
        Coupon::factory()->expired()->create(['code' => 'OLD']);
        Coupon::factory()->create(['code' => 'BIG', 'min_subtotal' => 200]);

        foreach (['NOPE' => 'Invalid or expired coupon code.', 'OLD' => 'Invalid or expired coupon code.', 'BIG' => 'This coupon requires a minimum order of $200.00.'] as $code => $error) {
            $quote = $this->quote([$this->line('4491026831')], ['couponCode' => $code]);

            $this->assertNull($quote['coupon']);
            $this->assertSame($error, $quote['couponError']);
            $this->assertSame(0.0, $quote['totals']['discount']);
        }

        $none = $this->quote([$this->line('4491026831')]);
        $this->assertNull($none['coupon']);
        $this->assertNull($none['couponError']);
    }

    public function test_free_shipping_starts_exactly_at_the_threshold(): void
    {
        $this->product(['price' => 100]);
        $this->product(['public_id' => '2', 'price' => 99.99]);

        $at = $this->quote([$this->line('4491026831')]);
        $below = $this->quote([$this->line('2')]);

        $this->assertSame(0.0, $at['totals']['shipping']);
        $this->assertSame(0, $at['totalsNpr']['shipping']);
        $this->assertSame(15.0, $below['totals']['shipping']);
        $this->assertSame(2025, $below['totalsNpr']['shipping']);
        $this->assertSame(['id' => 'standard', 'name' => 'Standard Worldwide Courier', 'deliveryTime' => '5–9 Business Days', 'price' => 15.0, 'freeThreshold' => 100.0], $below['totals']['shippingMethod']);
    }

    public function test_npr_override_is_used_and_free_shipping_is_decided_in_usd(): void
    {
        // NPR override far below the converted threshold: USD still decides.
        $this->product(['price' => 100, 'price_npr' => 5000]);

        $quote = $this->quote([$this->line('4491026831', 2)]);

        $this->assertSame(5000, $quote['items'][0]['priceNpr']);
        $this->assertSame(10000, $quote['items'][0]['lineTotalNpr']);
        $this->assertSame(200.0, $quote['items'][0]['lineTotal']);
        $this->assertSame(0, $quote['totalsNpr']['shipping']);
        $this->assertSame(10000, $quote['totalsNpr']['total']);
    }

    public function test_line_problems_are_reported_as_issues(): void
    {
        $this->product(['public_id' => 'inactive', 'is_active' => false]);
        $this->product(['public_id' => 'empty', 'stock_quantity' => 0]);
        $this->product(['public_id' => 'few', 'stock_quantity' => 2]);
        $options = $this->product(['public_id' => 'opts']);
        $options->colors()->create(['name' => 'Bronze', 'hex' => '#A87C4F', 'sort_order' => 1]);
        $options->sizes()->create(['label' => 'Large', 'sort_order' => 1]);
        $this->product(['public_id' => 'plain']);

        $quote = $this->quote([
            $this->line('inactive'),
            $this->line('missing'),
            $this->line('empty'),
            $this->line('few', 3),
            $this->line('opts', 1, 'Silver', 'Small'),
            $this->line('plain'),
        ]);

        $codes = array_map(fn (array $issue): string => $issue['productId'].':'.$issue['code'], $quote['issues']);

        $this->assertSame([
            'inactive:unavailable',
            'missing:unavailable',
            'empty:out_of_stock',
            'few:insufficient_stock',
            'opts:invalid_color',
            'opts:invalid_size',
        ], $codes);
        $this->assertSame(2, $quote['issues'][3]['available']);
        $this->assertNull($quote['issues'][0]['available']);
        $this->assertSame(['empty', 'few', 'opts', 'plain'], array_column($quote['items'], 'productId'));
    }
}
