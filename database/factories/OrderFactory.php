<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CurrencyConverter;
use App\Services\OrderReferenceGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $rate = app(CurrencyConverter::class)->rate();
        $subtotalUsd = fake()->randomFloat(2, 40, 400);
        $shippingUsd = fake()->randomElement([0, 15, 35]);
        $totalUsd = $subtotalUsd + $shippingUsd;

        return [
            'reference' => app(OrderReferenceGenerator::class)->next(),
            'customer_id' => Customer::factory(),
            'coupon_id' => null,
            'coupon_code' => null,
            'shipping_method_id' => null,
            'shipping_method_name' => 'Standard Worldwide Courier',
            'status' => OrderStatus::Pending,
            'payment_status' => PaymentStatus::Pending,
            'payment_provider' => PaymentProvider::Cod,
            'display_currency' => Currency::Usd,
            'exchange_rate' => $rate,
            'subtotal_usd' => $subtotalUsd,
            'subtotal_npr' => round($subtotalUsd * $rate, 2),
            'discount_usd' => 0,
            'discount_npr' => 0,
            'shipping_usd' => $shippingUsd,
            'shipping_npr' => round($shippingUsd * $rate, 2),
            'tax_usd' => 0,
            'tax_npr' => 0,
            'total_usd' => $totalUsd,
            'total_npr' => round($totalUsd * $rate, 2),
            'shipping_address' => [
                'name' => fake()->name(),
                'line1' => fake()->streetAddress(),
                'city' => fake()->city(),
                'postcode' => fake()->postcode(),
                'country' => 'NP',
            ],
            'billing_address' => null,
            'shipping_country' => fake()->randomElement(['NP', 'US', 'GB', 'AU', 'DE']),
            'notes' => null,
            'placed_at' => fake()->dateTimeBetween('-60 days'),
            'ip_address' => null,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => OrderStatus::Cancelled,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'payment_status' => PaymentStatus::Paid,
        ]);
    }
}
