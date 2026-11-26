<?php

namespace Database\Factories;

use App\Enums\StockMovementReason;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    protected $model = StockMovement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $delta = fake()->numberBetween(-5, 10);

        return [
            'product_id' => Product::factory(),
            'delta' => $delta,
            'quantity_after' => max(0, fake()->numberBetween(0, 100)),
            'reason' => StockMovementReason::Manual,
            'order_id' => null,
            'user_id' => null,
            'note' => fake()->optional()->sentence(),
        ];
    }
}
