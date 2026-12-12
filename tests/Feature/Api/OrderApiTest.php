<?php

namespace Tests\Feature\Api;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderApiTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->product = Product::factory()->create(['public_id' => 'kh-00001', 'price' => 902.99, 'stock_quantity' => 5]);
        $this->product->colors()->create(['name' => 'Full Moon Bronze Patina', 'hex' => '#A87C4F', 'sort_order' => 1]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'items' => [['productId' => 'kh-00001', 'color' => 'Full Moon Bronze Patina', 'size' => '', 'quantity' => 1]],
            'paymentMethod' => 'cod',
            'currency' => 'NPR',
            'shippingAddress' => [
                'fullName' => 'Bijay Shrestha', 'email' => 'Bijay@Example.com', 'phone' => '9841000000',
                'address' => 'Thamel Marg 12', 'city' => 'Kathmandu', 'province' => 'Bagmati Province',
                'postalCode' => '44600', 'country' => 'Nepal', 'orderNotes' => 'Call upon arrival',
            ],
            'useShippingForBilling' => true,
            'billingAddress' => null,
            'cardNumber' => '4242424242424242', // ignored, never stored
        ], $overrides);
    }

    public function test_payment_method_must_serve_the_delivery_country(): void
    {
        $abroad = ['shippingAddress' => ['city' => 'Austin', 'province' => 'Texas', 'postalCode' => '78701', 'country' => 'United States']];

        $this->postJson('/api/v1/orders', $this->payload($abroad))->assertUnprocessable()->assertJsonValidationErrors('paymentMethod');
        $this->postJson('/api/v1/orders', $this->payload(['paymentMethod' => 'bank_transfer']))->assertUnprocessable()->assertJsonValidationErrors('paymentMethod');

        $this->postJson('/api/v1/orders', $this->payload([...$abroad, 'paymentMethod' => 'bank_transfer']))
            ->assertCreated()
            ->assertJsonPath('order.paymentMethod', 'bank_transfer');

        // Cash on delivery covers all of Nepal, not only the Kathmandu Valley.
        $this->postJson('/api/v1/orders', $this->payload(['shippingAddress' => ['city' => 'Pokhara', 'province' => 'Gandaki Province']]))
            ->assertCreated();
    }

    public function test_placing_an_order_creates_everything_and_decrements_stock(): void
    {
        $response = $this->postJson('/api/v1/orders', $this->payload())->assertCreated();

        $response->assertExactJsonStructure([
            'success',
            'order' => [
                'orderReference', 'createdAt',
                'items' => [['lineId', 'productId', 'color', 'size', 'quantity', 'addedAt', 'product', 'price', 'lineTotal']],
                'totals' => ['subtotal', 'shipping', 'estimatedTax', 'discount', 'total', 'shippingMethod'],
                'currency',
                'shippingAddress' => ['fullName', 'email', 'phone', 'address', 'city', 'province', 'postalCode', 'country', 'orderNotes'],
                'billingAddress' => ['fullName', 'address', 'city', 'province', 'postalCode', 'country'],
                'deliveryMethod', 'paymentMethod', 'paymentStatus', 'status', 'statusCode', 'isSimulated', 'message',
            ],
            'source',
        ]);

        $year = now()->year;
        $response->assertJsonPath('order.orderReference', "KRISAL-{$year}-00001")
            ->assertJsonPath('order.items.0.lineId', 'kh-00001_full moon bronze patina_standard')
            ->assertJsonPath('order.totals.total', 902.99)
            ->assertJsonPath('order.currency', 'USD')
            ->assertJsonPath('order.status', 'Order Placed — Hand-Packed in Kathmandu Atelier')
            ->assertJsonPath('order.statusCode', 'pending')
            ->assertJsonPath('order.paymentMethod', 'cod')
            ->assertJsonMissingPath('order.exchangeRate')
            ->assertJsonPath('order.billingAddress.city', 'Kathmandu');

        $this->assertSame(4, $this->product->fresh()->stock_quantity);
        $this->assertSame(1, StockMovement::query()->count());
        $customer = Customer::query()->sole();
        $this->assertSame('bijay@example.com', $customer->email);
        $this->assertSame('NP', $customer->country);
        $order = Order::query()->with('payments')->sole();
        $this->assertSame('cod', $order->payments->sole()->provider->value);
        $this->assertSame('NP', $order->shipping_country);
        $this->assertStringNotContainsString('4242', json_encode($order->toArray()));
    }

    public function test_insufficient_stock_returns_409_and_leaves_stock_unchanged(): void
    {
        $response = $this->postJson('/api/v1/orders', $this->payload(['items' => [['quantity' => 6]]]))
            ->assertStatus(409);

        $response->assertJsonPath('code', 'insufficient_stock')
            ->assertJsonPath('issues.0.available', 5)
            ->assertJsonPath('source', 'LARAVEL_API');

        $this->assertSame(5, $this->product->fresh()->stock_quantity);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_validation_errors_use_nested_dot_keys(): void
    {
        $this->postJson('/api/v1/orders', $this->payload([
            'paymentMethod' => 'bitcoin',
            'useShippingForBilling' => false,
            'shippingAddress' => ['email' => 'not-an-email', 'country' => 'Atlantis'],
        ]))
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => [
                'paymentMethod', 'shippingAddress.email', 'shippingAddress.country',
                'billingAddress.fullName', 'billingAddress.address', 'billingAddress.city',
            ], 'source']);
    }

    public function test_only_cash_on_delivery_is_accepted_for_now(): void
    {
        foreach (['fonepay', 'card'] as $method) {
            $this->postJson('/api/v1/orders', $this->payload(['paymentMethod' => $method]))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['paymentMethod']);
        }
    }

    public function test_an_invalid_coupon_is_a_422_on_coupon_code(): void
    {
        $this->postJson('/api/v1/orders', $this->payload(['couponCode' => 'NOPE']))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['couponCode']]);

        $this->assertSame(5, $this->product->fresh()->stock_quantity);
    }

    public function test_idempotent_replay_returns_the_same_order_without_double_decrement(): void
    {
        $first = $this->postJson('/api/v1/orders', $this->payload(), ['Idempotency-Key' => 'abc-123'])->assertCreated();
        $second = $this->postJson('/api/v1/orders', $this->payload(), ['Idempotency-Key' => 'abc-123'])->assertOk();

        $this->assertSame($first->json('order'), $second->json('order'));
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(4, $this->product->fresh()->stock_quantity);
    }

    public function test_coupon_usage_limit_is_enforced_across_orders(): void
    {
        Coupon::factory()->create(['code' => 'ONCE', 'max_uses' => 1]);

        $this->postJson('/api/v1/orders', $this->payload(['couponCode' => 'ONCE']))->assertCreated();
        $this->postJson('/api/v1/orders', $this->payload(['couponCode' => 'once']))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['couponCode']]);

        $this->assertSame(1, Coupon::query()->sole()->used_count);
        $this->assertSame(1, Order::query()->count());
    }

    public function test_successive_orders_get_unique_sequential_references(): void
    {
        $refs = collect(range(1, 3))->map(
            fn () => $this->postJson('/api/v1/orders', $this->payload())->assertCreated()->json('order.orderReference'),
        );

        $year = now()->year;
        $this->assertSame(["KRISAL-{$year}-00001", "KRISAL-{$year}-00002", "KRISAL-{$year}-00003"], $refs->all());
    }

    public function test_order_lookup_requires_the_matching_email(): void
    {
        $placed = $this->postJson('/api/v1/orders', $this->payload())->json('order');
        $ref = $placed['orderReference'];

        $this->getJson("/api/v1/orders/{$ref}?email=BIJAY@example.com")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('order', $placed);

        $notFound = ['message' => 'Order not found.', 'source' => 'LARAVEL_API'];

        $this->getJson("/api/v1/orders/{$ref}?email=other@example.com")->assertNotFound()->assertExactJson($notFound);
        $this->getJson("/api/v1/orders/{$ref}")->assertNotFound()->assertExactJson($notFound);
        $this->getJson('/api/v1/orders/KRISAL-2000-99999?email=bijay@example.com')->assertNotFound()->assertExactJson($notFound);
    }

    public function test_checkout_is_throttled_with_a_json_429(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/orders', []);
        }

        $this->postJson('/api/v1/orders', [])
            ->assertStatus(429)
            ->assertJsonPath('source', 'LARAVEL_API')
            ->assertJsonStructure(['message']);
    }

    public function test_cors_preflight_allows_the_frontend_headers(): void
    {
        $response = $this->call('OPTIONS', '/api/v1/orders', server: [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'Content-Type, Idempotency-Key',
        ]);

        $response->assertNoContent();
        $this->assertSame('http://localhost:5173', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertStringContainsStringIgnoringCase('idempotency-key', (string) $response->headers->get('Access-Control-Allow-Headers'));
        $this->assertNull($response->headers->get('Access-Control-Allow-Credentials'));
    }
}
