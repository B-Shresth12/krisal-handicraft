<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->optional()->phoneNumber(),
            'country' => fake()->randomElement(['NP', 'US', 'GB', 'AU', 'DE']),
        ];
    }

    /**
     * A customer with an account (password "secret123") and a verified email.
     */
    public function registered(bool $verified = true): static
    {
        return $this->afterMaking(function ($customer) use ($verified): void {
            $customer->password = 'secret123';
            $customer->email_verified_at = $verified ? now() : null;
        });
    }
}
