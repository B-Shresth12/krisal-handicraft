<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\CustomerAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerAddressApiTest extends TestCase
{
    use RefreshDatabase;

    private function address(array $overrides = []): array
    {
        return array_merge([
            'label' => 'Home', 'fullName' => 'Bijay Shrestha', 'phone' => '9841000000', 'address' => 'Thamel Marg 12',
            'city' => 'Kathmandu', 'province' => 'Bagmati Province', 'postalCode' => '44600', 'country' => 'Nepal',
        ], $overrides);
    }

    private function actingAsCustomer(): Customer
    {
        $customer = Customer::factory()->registered()->create();
        Sanctum::actingAs($customer, ['customer'], 'customer');

        return $customer;
    }

    public function test_crud_and_the_single_default_invariant(): void
    {
        $customer = $this->actingAsCustomer();

        $first = $this->postJson('/api/v1/me/addresses', $this->address())->assertCreated();
        $first->assertExactJsonStructure(['address' => ['id', 'label', 'fullName', 'phone', 'address', 'city', 'province', 'postalCode', 'country', 'isDefault'], 'source'])
            ->assertJsonPath('address.isDefault', true);

        $second = $this->postJson('/api/v1/me/addresses', $this->address(['label' => null]))->assertCreated();
        $second->assertJsonPath('address.isDefault', false)->assertJsonMissingPath('address.label');

        $secondId = $second->json('address.id');
        $this->postJson("/api/v1/me/addresses/{$secondId}/default")->assertOk()->assertJsonPath('address.isDefault', true);
        $this->assertSame(1, $customer->addresses()->where('is_default', true)->count());

        $this->patchJson("/api/v1/me/addresses/{$secondId}", ['city' => 'Lalitpur'])->assertOk()->assertJsonPath('address.city', 'Lalitpur');
        $this->patchJson("/api/v1/me/addresses/{$secondId}", ['country' => 'Atlantis'])->assertStatus(422);

        // Deleting the default promotes the remaining address.
        $this->deleteJson("/api/v1/me/addresses/{$secondId}")->assertOk()->assertJsonPath('message', 'Address deleted.');
        $this->assertTrue(CustomerAddress::query()->sole()->is_default);

        $this->getJson('/api/v1/me/addresses')->assertOk()->assertJsonCount(1, 'addresses');
    }

    public function test_validation_matches_checkout_and_the_limit_is_ten(): void
    {
        $this->actingAsCustomer();

        $this->postJson('/api/v1/me/addresses', ['fullName' => 'B', 'phone' => '1', 'address' => 'abc', 'country' => 'Atlantis'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['fullName', 'phone', 'address', 'city', 'province', 'postalCode', 'country']]);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/me/addresses', $this->address())->assertCreated();
        }

        $this->postJson('/api/v1/me/addresses', $this->address())->assertStatus(422)->assertJsonStructure(['errors' => ['address']]);
    }

    public function test_customers_cannot_see_or_change_each_others_addresses(): void
    {
        $owner = Customer::factory()->registered()->create();
        $address = $owner->addresses()->create([
            'full_name' => 'Owner', 'phone' => '9841000000', 'address' => 'Street 1', 'city' => 'Kathmandu',
            'province' => 'Bagmati', 'postal_code' => '44600', 'country' => 'Nepal', 'is_default' => true,
        ]);

        $this->actingAsCustomer();

        $this->getJson('/api/v1/me/addresses')->assertOk()->assertJsonCount(0, 'addresses');
        $this->patchJson("/api/v1/me/addresses/{$address->id}", ['city' => 'Pokhara'])->assertNotFound();
        $this->deleteJson("/api/v1/me/addresses/{$address->id}")->assertNotFound();
        $this->postJson("/api/v1/me/addresses/{$address->id}/default")->assertNotFound();

        $this->assertSame('Kathmandu', $address->fresh()->city);
    }
}
