<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\StockMovement;
use App\Services\OrderCancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sizes are the sellable variants: each has its own USD and NPR price and
 * its own stock, and the product shows the lowest price and the total stock.
 */
class SizeVariantsTest extends TestCase
{
    use RefreshDatabase;

    private Product $bowl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bowl = Product::factory()->create(['public_id' => 'kh-00001', 'price' => 999, 'price_npr' => 999, 'stock_quantity' => 99]);
        $this->bowl->colors()->createMany([
            ['name' => 'Bronze', 'hex' => '#A87C4F', 'sort_order' => 1],
            ['name' => 'Gold', 'hex' => '#D49A56', 'sort_order' => 2],
        ]);
        $this->bowl->sizes()->createMany([
            ['label' => '6 Inch', 'price' => 120, 'price_npr' => 16000, 'stock_quantity' => 3, 'sort_order' => 1],
            ['label' => '9 Inch', 'price' => 250, 'price_npr' => 33000, 'stock_quantity' => 0, 'sort_order' => 2],
        ]);
    }

    private function line(string $size, int $quantity = 1, string $color = 'Bronze'): array
    {
        return ['lineId' => "kh-00001_{$color}_{$size}", 'productId' => 'kh-00001', 'color' => $color, 'size' => $size, 'quantity' => $quantity];
    }

    private function order(array $items): array
    {
        return [
            'items' => $items,
            'paymentMethod' => 'cod',
            'shippingAddress' => [
                'fullName' => 'Bijay Shrestha', 'email' => 'bijay@example.com', 'phone' => '9841000000',
                'address' => 'Thamel Marg 12', 'city' => 'Kathmandu', 'province' => 'Bagmati Province',
                'postalCode' => '44600', 'country' => 'Nepal',
            ],
            'useShippingForBilling' => true,
        ];
    }

    public function test_the_product_shows_its_lowest_size_price_and_total_stock(): void
    {
        $this->bowl->refresh();

        $this->assertSame('120.00', $this->bowl->price);
        $this->assertSame('16000.00', $this->bowl->price_npr);
        $this->assertSame(3, $this->bowl->stock_quantity);
    }

    public function test_sizes_are_sent_with_their_price_in_the_visitor_currency_and_their_stock(): void
    {
        $this->getJson('/api/v1/products/kh-00001')->assertOk()
            ->assertJsonPath('product.price', 120)
            ->assertJsonPath('product.sizes', [
                ['label' => '6 Inch', 'price' => 120, 'stockStatus' => 'in_stock', 'stockCount' => 3],
                ['label' => '9 Inch', 'price' => 250, 'stockStatus' => 'out_of_stock', 'stockCount' => 0],
            ]);

        $this->getJson('/api/v1/products/kh-00001', ['CF-IPCountry' => 'NP'])->assertOk()
            ->assertJsonPath('product.price', 16000)
            ->assertJsonPath('product.sizes.1.price', 33000);
    }

    public function test_a_quote_prices_each_line_at_its_size_and_checks_that_size_stock(): void
    {
        $quote = $this->postJson('/api/v1/cart/quote', ['items' => [$this->line('6 inch', 2), $this->line('9 Inch')]])->assertOk();

        $quote->assertJsonPath('items.0.price', 120)
            ->assertJsonPath('items.0.lineTotal', 240)
            ->assertJsonPath('items.1.price', 250)
            ->assertJsonPath('issues.0.code', 'out_of_stock')
            ->assertJsonPath('totals.subtotal', 240);

        $this->postJson('/api/v1/cart/quote', ['items' => [$this->line('6 Inch', 2)]], ['CF-IPCountry' => 'NP'])
            ->assertJsonPath('totals.total', 32000);
    }

    public function test_colours_of_one_size_share_its_stock_at_checkout(): void
    {
        $this->postJson('/api/v1/orders', $this->order([
            ['productId' => 'kh-00001', 'color' => 'Bronze', 'size' => '6 Inch', 'quantity' => 2],
            ['productId' => 'kh-00001', 'color' => 'Gold', 'size' => '6 Inch', 'quantity' => 2],
        ]))->assertStatus(409)->assertJsonPath('code', 'insufficient_stock');
    }

    public function test_an_order_takes_stock_from_its_size_and_cancelling_returns_it(): void
    {
        $small = ProductSize::query()->where('label', '6 Inch')->firstOrFail();

        $this->postJson('/api/v1/orders', $this->order([
            ['productId' => 'kh-00001', 'color' => 'Gold', 'size' => '6 Inch', 'quantity' => 2],
        ]))->assertCreated();

        $order = Order::query()->with('items')->firstOrFail();
        $this->assertSame($small->id, $order->items[0]->product_size_id);
        $this->assertSame('240.00', $order->subtotal_usd);
        $this->assertSame('32000.00', $order->subtotal_npr);
        $this->assertSame(1, $small->fresh()->stock_quantity);
        $this->assertSame(1, $this->bowl->fresh()->stock_quantity);
        $this->assertSame([$small->id, 1], [StockMovement::query()->sole()->product_size_id, StockMovement::query()->sole()->quantity_after]);

        app(OrderCancellationService::class)->cancel($order);

        $this->assertSame(3, $small->fresh()->stock_quantity);
        $this->assertSame(3, $this->bowl->fresh()->stock_quantity);
    }

    public function test_a_manual_size_stock_edit_is_logged_and_updates_the_product_totals(): void
    {
        ProductSize::query()->where('label', '9 Inch')->firstOrFail()->update(['stock_quantity' => 5, 'price' => 90]);

        $movement = StockMovement::query()->sole();
        $this->assertSame([5, 5, 'manual'], [$movement->delta, $movement->quantity_after, $movement->reason->value]);
        $this->assertNotNull($movement->product_size_id);

        $this->bowl->refresh();
        $this->assertSame(8, $this->bowl->stock_quantity);
        $this->assertSame('90.00', $this->bowl->price);
    }
}
