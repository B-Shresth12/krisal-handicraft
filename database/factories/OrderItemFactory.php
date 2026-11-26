<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\CurrencyConverter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $rate = app(CurrencyConverter::class)->rate();
        $quantity = fake()->numberBetween(1, 3);
        $unitUsd = fake()->randomFloat(2, 20, 200);

        return [
            'order_id' => Order::factory(),
            'product_id' => null,
            'product_public_id' => null,
            'product_name' => fake()->words(3, true),
            'color_name' => null,
            'size_label' => null,
            'quantity' => $quantity,
            'unit_price_usd' => $unitUsd,
            'unit_price_npr' => round($unitUsd * $rate, 2),
            'line_total_usd' => round($unitUsd * $quantity, 2),
            'line_total_npr' => round($unitUsd * $quantity * $rate, 2),
        ];
    }
}
