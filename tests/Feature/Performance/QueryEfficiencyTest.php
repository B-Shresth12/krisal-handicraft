<?php

namespace Tests\Feature\Performance;

use App\Enums\StockMovementReason;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\CartService;
use App\Services\OrderCancellationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\CountsQueries;
use Tests\TestCase;

class QueryEfficiencyTest extends TestCase
{
    use BuildsCatalog, CountsQueries, RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function order(int $lines, int $quantity = 1, string $email = 'b@example.com'): array
    {
        return [
            'items' => collect(range(1, $lines))->map(fn (int $i): array => ['productId' => 'p'.$i, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => $quantity])->all(),
            'paymentMethod' => 'cod',
            'currency' => 'USD',
            'useShippingForBilling' => true,
            'shippingAddress' => ['fullName' => 'Bijay Shrestha', 'email' => $email, 'phone' => '9841000000', 'address' => 'Thamel Marg 12', 'city' => 'Kathmandu', 'province' => 'Bagmati', 'postalCode' => '44600', 'country' => 'Nepal'],
        ];
    }

    public function test_product_list_query_count_does_not_grow_with_rows(): void
    {
        $this->buildCatalog(20);

        $this->assertQueryCountDoesNotScale(
            fn () => $this->getJson('/api/v1/products?limit=2')->assertOk(),
            fn () => $this->getJson('/api/v1/products?limit=20')->assertOk(),
            0,
            'GET /products',
        );
    }

    public function test_checkout_query_count_does_not_grow_with_lines(): void
    {
        $this->buildCatalog(10);
        $this->postJson('/api/v1/orders', $this->order(1))->assertCreated(); // creates the customer and counter

        $this->assertQueryCountDoesNotScale(
            fn () => $this->postJson('/api/v1/orders', $this->order(1))->assertCreated(),
            fn () => $this->postJson('/api/v1/orders', $this->order(10))->assertCreated(),
            0,
            'POST /orders',
        );

        $order = Order::query()->latest('id')->first();
        $this->assertSame(10, $order->items()->count());
        $this->assertSame(10, StockMovement::query()->where('order_id', $order->id)->where('reason', StockMovementReason::OrderPlaced->value)->count());
        $this->assertSame(47, (int) Product::query()->where('public_id', 'p1')->value('stock_quantity'));
    }

    public function test_lines_of_one_product_are_checked_against_its_combined_stock(): void
    {
        $this->buildCatalog(1);
        Product::query()->where('public_id', 'p1')->update(['stock_quantity' => 3]);

        $payload = $this->order(1, 2);
        $payload['items'][] = ['productId' => 'p1', 'color' => 'Gold', 'size' => 'Large', 'quantity' => 2];

        $this->postJson('/api/v1/orders', $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'insufficient_stock');

        $this->assertSame(3, (int) Product::query()->where('public_id', 'p1')->value('stock_quantity'));
        $this->assertSame(0, Order::query()->count());
    }

    public function test_cancellation_restocks_every_line_in_bulk(): void
    {
        $this->buildCatalog(3);
        $this->postJson('/api/v1/orders', $this->order(3, 2))->assertCreated();

        $this->assertSame(48, (int) Product::query()->where('public_id', 'p2')->value('stock_quantity'));

        app(OrderCancellationService::class)->cancel(Order::query()->sole());

        $this->assertSame(50, (int) Product::query()->where('public_id', 'p2')->value('stock_quantity'));
        $this->assertSame(3, StockMovement::query()->where('reason', StockMovementReason::OrderCancelled->value)->count());
    }

    public function test_page_and_per_page_add_meta_and_limit_rows(): void
    {
        $this->buildCatalog(12);

        $this->getJson('/api/v1/products?page=2&perPage=5')
            ->assertOk()
            ->assertJsonCount(5, 'products')
            ->assertJsonPath('products.0.id', 'p6')
            ->assertJsonPath('total', 12)
            ->assertJsonPath('meta', ['currentPage' => 2, 'lastPage' => 3, 'perPage' => 5, 'total' => 12]);

        $this->getJson('/api/v1/products')->assertOk()->assertJsonMissingPath('meta')->assertJsonCount(12, 'products');
    }

    public function test_unpaginated_list_is_capped_by_config(): void
    {
        $this->buildCatalog(5);
        config(['shop.max_products_per_request' => 3]);

        $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(3, 'products')->assertJsonPath('total', 5);
    }

    public function test_cart_merge_upserts_in_constant_queries_and_caps_quantity(): void
    {
        $products = $this->buildCatalog(10);
        $customerCart = Cart::query()->create(['token' => null]);
        $customerCart->items()->create(['product_id' => $products[0]->id, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 98]);

        $guest = Cart::query()->create(['token' => '0b5a6f5e-8c7d-4e2a-9b1c-3d4e5f607182']);

        foreach ($products as $product) {
            $guest->items()->create(['product_id' => $product->id, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 5]);
        }

        $this->assertQueryCountAtMost(8, fn () => app(CartService::class)->merge($customerCart, '0b5a6f5e-8c7d-4e2a-9b1c-3d4e5f607182'), 'cart merge of 10 lines');

        $this->assertSame(10, $customerCart->items()->count());
        $this->assertSame(Cart::MAX_LINE_QUANTITY, (int) $customerCart->items()->where('product_id', $products[0]->id)->value('quantity'));
        $this->assertNull(Cart::query()->find($guest->id));
    }
}
