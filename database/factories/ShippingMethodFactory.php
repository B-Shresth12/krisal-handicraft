<?php

namespace Database\Factories;

use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShippingMethod>
 */
class ShippingMethodFactory extends Factory
{
    protected $model = ShippingMethod::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $price = fake()->randomFloat(2, 5, 60);

        return [
            'shipping_zone_id' => ShippingZone::factory(),
            'code' => fake()->unique()->slug(2),
            'name' => fake()->words(3, true),
            'delivery_time' => fake()->randomElement(['3-5 Business Days', '5-9 Business Days']),
            'price' => $price,
            'price_npr' => null,
            'free_threshold' => fake()->boolean(50) ? round($price * 5, 2) : null,
            'free_threshold_npr' => null,
            'sort_order' => fake()->numberBetween(0, 100),
            'is_active' => true,
        ];
    }
}
