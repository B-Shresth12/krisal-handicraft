<?php

namespace Tests\Feature\Api;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ServerCartApiTest extends TestCase
{
    use FreshAuthPerRequest, RefreshDatabase;

    private const GUEST = '0b5a6f5e-8c7d-4e2a-9b1c-3d4e5f607182';

    private const OTHER_GUEST = '1c6b7a6f-9d8e-4f3b-8c2d-4e5f60718293';

    private Product $bowl;

    protected function setUp(): void
    {
        parent::setUp();

        $zone = ShippingZone::factory()->worldwide()->create();
        ShippingMethod::factory()->create(['shipping_zone_id' => $zone->id, 'code' => 'standard', 'price' => 15, 'free_threshold' => 100, 'sort_order' => 1]);
        ShippingMethod::factory()->create(['shipping_zone_id' => $zone->id, 'code' => 'express', 'price' => 35, 'free_threshold' => null, 'sort_order' => 2]);

        $this->bowl = Product::factory()->create(['public_id' => '4491026831', 'price' => 50, 'stock_quantity' => 5]);
        $this->bowl->colors()->create(['name' => 'Bronze', 'hex' => '#A87C4F', 'sort_order' => 1]);
        $this->bowl->sizes()->create(['label' => '4/5 inch Set', 'sort_order' => 1]);
    }

    private function guest(string $token = self::GUEST): array
    {
        return ['X-Guest-Token' => $token];
    }

    private function addBowl(array $headers, int $quantity = 1): TestResponse
    {
        return $this->postJson('/api/v1/cart/items', ['productId' => '4491026831', 'color' => 'Bronze', 'size' => '4/5 inch Set', 'quantity' => $quantity], $headers);
    }

    private function bearer(Customer $customer): array
    {
        return ['Authorization' => 'Bearer '.$customer->createToken('storefront', ['customer'])->plainTextToken];
    }

    public function test_guest_token_is_required_and_must_be_a_uuid_v4(): void
    {
        $this->getJson('/api/v1/cart')->assertStatus(422)->assertExactJson([
            'message' => 'X-Guest-Token header is required.', 'code' => 'guest_token_required', 'source' => 'LARAVEL_API',
        ]);

        $this->getJson('/api/v1/cart', ['X-Guest-Token' => 'not-a-uuid'])->assertStatus(422)->assertJsonStructure(['errors' => ['X-Guest-Token']]);
        $this->getJson('/api/v1/wishlist')->assertStatus(422)->assertJsonPath('code', 'guest_token_required');
    }

    public function test_cart_response_shape_and_add_update_remove_clear(): void
    {
        $empty = $this->getJson('/api/v1/cart', $this->guest())->assertOk();
        $empty->assertExactJsonStructure(['items', 'itemCount', 'totals' => ['subtotal', 'shipping', 'estimatedTax', 'discount', 'total', 'shippingMethod' => ['id', 'name', 'deliveryTime', 'price', 'freeThreshold']], 'totalsNpr' => ['subtotal', 'shipping', 'estimatedTax', 'discount', 'total'], 'coupon', 'couponError', 'deliveryMethod', 'issues', 'source'])
            ->assertJsonPath('itemCount', 0)->assertJsonPath('deliveryMethod', 'standard');

        $added = $this->addBowl($this->guest(), 2)->assertCreated();
        $lineId = '4491026831_bronze_4/5 inch set';
        $added->assertJsonPath('items.0.lineId', $lineId)
            ->assertJsonPath('items.0.quantity', 2)
            ->assertJsonPath('itemCount', 2)
            ->assertJsonPath('totals.subtotal', 100);
        $this->assertIsInt($added->json('items.0.addedAt'));
        $this->assertGreaterThan(1_700_000_000_000, $added->json('items.0.addedAt'));

        // Quantities add up on the same line.
        $this->addBowl($this->guest(), 1)->assertCreated()->assertJsonPath('items.0.quantity', 3);

        $this->patchJson('/api/v1/cart/items', ['lineId' => $lineId, 'quantity' => 1], $this->guest())->assertOk()->assertJsonPath('itemCount', 1);

        // lineId with "/" and spaces travels in the query string.
        $this->deleteJson('/api/v1/cart/items?lineId='.rawurlencode($lineId), [], $this->guest())->assertOk()->assertJsonPath('itemCount', 0);

        $this->addBowl($this->guest());
        $this->patchJson('/api/v1/cart/items', ['lineId' => $lineId, 'quantity' => 0], $this->guest())->assertOk()->assertJsonPath('items', []);

        $this->addBowl($this->guest());
        $this->deleteJson('/api/v1/cart', [], $this->guest())->assertOk()->assertJsonPath('itemCount', 0);
        $this->patchJson('/api/v1/cart/items', ['lineId' => 'nope', 'quantity' => 1], $this->guest())->assertNotFound();
    }

    public function test_add_validates_product_options_and_stock(): void
    {
        $this->postJson('/api/v1/cart/items', ['productId' => 'missing'], $this->guest())->assertNotFound()
            ->assertExactJson(['message' => 'Product not found.', 'source' => 'LARAVEL_API']);

        $this->postJson('/api/v1/cart/items', ['productId' => '4491026831', 'color' => 'Silver', 'size' => '4/5 inch Set'], $this->guest())
            ->assertStatus(422)->assertJsonStructure(['errors' => ['color']]);

        $this->addBowl($this->guest(), 6)->assertStatus(409)
            ->assertJsonPath('code', 'insufficient_stock')
            ->assertJsonPath('issues.0.available', 5)
            ->assertJsonPath('issues.0.lineId', '4491026831_bronze_4/5 inch set');

        Product::factory()->outOfStock()->create(['public_id' => 'empty']);
        $this->postJson('/api/v1/cart/items', ['productId' => 'empty'], $this->guest())->assertStatus(409)->assertJsonPath('code', 'out_of_stock');
        $this->assertSame(0, Cart::query()->sole()->items()->count());
    }

    public function test_guest_and_customer_carts_are_isolated(): void
    {
        $customer = Customer::factory()->registered()->create();
        $this->addBowl($this->guest());

        $this->getJson('/api/v1/cart', $this->guest(self::OTHER_GUEST))->assertOk()->assertJsonPath('itemCount', 0);
        $this->getJson('/api/v1/cart', $this->bearer($customer))->assertOk()->assertJsonPath('itemCount', 0);
    }

    public function test_coupon_and_shipping_are_persisted(): void
    {
        Coupon::factory()->create(['code' => 'KRISAL10', 'value' => 10]);
        $this->addBowl($this->guest());

        $this->putJson('/api/v1/cart/coupon', ['code' => 'nope'], $this->guest())->assertStatus(422)
            ->assertJsonPath('errors.code.0', 'Invalid or expired coupon code.');

        $this->putJson('/api/v1/cart/coupon', ['code' => ' krisal10 '], $this->guest())->assertOk()->assertJsonPath('coupon.code', 'KRISAL10');
        $this->putJson('/api/v1/cart/shipping', ['deliveryMethod' => 'teleport'], $this->guest())->assertStatus(422);
        $this->putJson('/api/v1/cart/shipping', ['deliveryMethod' => 'express', 'country' => 'Nepal'], $this->guest())->assertOk();

        $this->getJson('/api/v1/cart', $this->guest())->assertOk()
            ->assertJsonPath('coupon.code', 'KRISAL10')
            ->assertJsonPath('totals.discount', 5)
            ->assertJsonPath('deliveryMethod', 'express')
            ->assertJsonPath('totals.shippingMethod.id', 'express');

        $this->deleteJson('/api/v1/cart/coupon', [], $this->guest())->assertOk()->assertJsonPath('coupon', null);
    }

    public function test_merge_on_login_sums_quantities_and_deletes_the_guest_cart(): void
    {
        Coupon::factory()->create(['code' => 'GUEST5', 'value' => 5]);
        $this->bowl->update(['stock_quantity' => 200]);
        $customer = Customer::factory()->registered()->create();
        $auth = $this->bearer($customer);

        $this->addBowl($auth, 2);
        $this->addBowl($this->guest(), 98);
        $this->putJson('/api/v1/cart/coupon', ['code' => 'GUEST5'], $this->guest());

        $this->postJson('/api/v1/cart/merge', [], $auth)->assertStatus(422)->assertJsonPath('code', 'guest_token_required');

        $merged = $this->postJson('/api/v1/cart/merge', [], $auth + $this->guest())->assertOk();
        $merged->assertJsonPath('items.0.quantity', 99)->assertJsonPath('coupon.code', 'GUEST5');
        $this->assertNull(Cart::query()->where('token', self::GUEST)->first());

        // Idempotent when the guest cart is gone.
        $this->postJson('/api/v1/cart/merge', [], $auth + $this->guest())->assertOk()->assertJsonPath('items.0.quantity', 99);
        $this->postJson('/api/v1/cart/merge', [], $this->guest())->assertUnauthorized();
    }

    public function test_import_skips_unknown_products_and_caps_quantities(): void
    {
        $plain = Product::factory()->create(['public_id' => 'plain', 'stock_quantity' => 10]);
        Product::factory()->create(['public_id' => 'hidden', 'is_active' => false]);

        $this->postJson('/api/v1/cart/import', ['items' => [
            ['productId' => 'plain', 'quantity' => 60],
            ['productId' => 'plain', 'quantity' => 60],
            ['productId' => 'hidden', 'quantity' => 1],
            ['productId' => 'missing', 'quantity' => 1],
        ]], $this->guest())->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.productId', $plain->public_id)
            ->assertJsonPath('items.0.quantity', 99)
            ->assertJsonPath('issues.0.code', 'insufficient_stock');
    }

    private function checkout(array $headers, array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/orders', array_merge([
            'paymentMethod' => 'cod',
            'currency' => 'USD',
            'shippingAddress' => [
                'fullName' => 'Bijay Shrestha', 'email' => 'typed@example.com', 'phone' => '9841000000',
                'address' => 'Thamel Marg 12', 'city' => 'Kathmandu', 'province' => 'Bagmati Province',
                'postalCode' => '44600', 'country' => 'Nepal',
            ],
            'useShippingForBilling' => true,
        ], $overrides), $headers);
    }

    public function test_checkout_uses_the_server_cart_and_clears_it(): void
    {
        Coupon::factory()->create(['code' => 'KRISAL10', 'value' => 10]);
        $customer = Customer::factory()->registered()->create(['email' => 'owner@example.com']);
        $auth = $this->bearer($customer);

        $this->checkout($auth)->assertStatus(422)->assertJsonStructure(['errors' => ['items']]);

        $this->addBowl($auth, 2);
        $this->putJson('/api/v1/cart/coupon', ['code' => 'KRISAL10'], $auth);

        $order = $this->checkout($auth)->assertCreated();
        $order->assertJsonPath('order.totals.discount', 10)->assertJsonPath('order.items.0.quantity', 2);

        $this->assertSame($customer->id, Order::query()->sole()->customer_id);
        $this->assertSame(1, Customer::query()->count());
        $this->getJson('/api/v1/cart', $auth)->assertJsonPath('itemCount', 0)->assertJsonPath('coupon', null);
    }

    public function test_a_failed_checkout_keeps_the_cart(): void
    {
        $this->addBowl($this->guest(), 5);
        $this->bowl->update(['stock_quantity' => 1]);

        $this->checkout($this->guest())->assertStatus(409);

        $this->getJson('/api/v1/cart', $this->guest())->assertJsonPath('itemCount', 5);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_prune_deletes_only_idle_guest_carts(): void
    {
        $customer = Customer::factory()->create();
        $idleGuest = Cart::query()->create(['token' => self::GUEST, 'last_activity_at' => now()->subDays(31)]);
        $freshGuest = Cart::query()->create(['token' => self::OTHER_GUEST, 'last_activity_at' => now()->subDays(29)]);
        $idleCustomer = Cart::query()->create(['customer_id' => $customer->id, 'last_activity_at' => now()->subDays(90)]);

        $this->artisan('carts:prune')->assertSuccessful();

        $this->assertNull($idleGuest->fresh());
        $this->assertNotNull($freshGuest->fresh());
        $this->assertNotNull($idleCustomer->fresh());
    }
}
