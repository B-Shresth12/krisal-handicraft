<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Product;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WishlistApiTest extends TestCase
{
    use FreshAuthPerRequest, RefreshDatabase;

    private const GUEST = ['X-Guest-Token' => '0b5a6f5e-8c7d-4e2a-9b1c-3d4e5f607182'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['a', 'b', 'c'] as $id) {
            Product::factory()->create(['public_id' => $id]);
        }
    }

    private function bearer(Customer $customer): array
    {
        return ['Authorization' => 'Bearer '.$customer->createToken('storefront', ['customer'])->plainTextToken];
    }

    public function test_add_is_idempotent_and_keeps_order(): void
    {
        $this->postJson('/api/v1/wishlist/items', ['productId' => 'b'], self::GUEST)->assertOk();
        $this->postJson('/api/v1/wishlist/items', ['productId' => 'a'], self::GUEST)->assertOk();
        $response = $this->postJson('/api/v1/wishlist/items', ['productId' => 'b'], self::GUEST)->assertOk();

        $this->assertSame(['ids', 'products', 'count', 'source'], array_keys($response->json()));
        $response->assertJsonStructure(['products' => ['*' => ['id', 'slug', 'name', 'price', 'priceNpr']]])
            ->assertJsonPath('ids', ['b', 'a'])
            ->assertJsonPath('count', 2)
            ->assertJsonPath('products.1.id', 'a');

        $this->postJson('/api/v1/wishlist/items', ['productId' => 'missing'], self::GUEST)->assertNotFound()
            ->assertJsonPath('message', 'Product not found.');
    }

    public function test_inactive_products_are_hidden_remove_and_clear(): void
    {
        $this->postJson('/api/v1/wishlist/sync', ['ids' => ['a', 'b', 'missing']], self::GUEST)->assertOk()->assertJsonPath('ids', ['a', 'b']);

        Product::query()->where('public_id', 'a')->update(['is_active' => false]);
        $this->getJson('/api/v1/wishlist', self::GUEST)->assertJsonPath('ids', ['b']);

        $this->deleteJson('/api/v1/wishlist/items/b', [], self::GUEST)->assertOk()->assertJsonPath('count', 0);
        $this->deleteJson('/api/v1/wishlist', [], self::GUEST)->assertOk()->assertJsonPath('ids', []);
        $this->assertSame(0, WishlistItem::query()->count());
    }

    public function test_merge_unions_the_guest_wishlist_into_the_customer(): void
    {
        $customer = Customer::factory()->registered()->create();
        $auth = $this->bearer($customer);

        $this->postJson('/api/v1/wishlist/items', ['productId' => 'a'], $auth);
        $this->postJson('/api/v1/wishlist/sync', ['ids' => ['a', 'c']], self::GUEST);

        // The customer's list is separate from the guest's.
        $this->getJson('/api/v1/wishlist', $auth)->assertJsonPath('ids', ['a']);

        $this->postJson('/api/v1/wishlist/merge', [], $auth + self::GUEST)->assertOk()->assertJsonPath('ids', ['a', 'c']);
        $this->getJson('/api/v1/wishlist', self::GUEST)->assertJsonPath('ids', []);
        $this->postJson('/api/v1/wishlist/merge', [], $auth + self::GUEST)->assertOk()->assertJsonPath('count', 2);
    }
}
