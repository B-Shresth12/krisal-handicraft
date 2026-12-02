<?php

namespace Database\Factories;

use App\Enums\ReviewStatus;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    protected $model = Review::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_ref' => null,
            'product_id' => null,
            'product_title' => null,
            'product_public_id' => null,
            'author_name' => fake()->name(),
            'rating' => fake()->numberBetween(3, 5),
            'title' => null,
            'comment' => fake()->sentence(),
            'reviewed_at' => fake()->dateTimeBetween('-1 year')->format('Y-m-d'),
            'status' => ReviewStatus::Approved,
            'source' => 'imported',
            'is_featured' => false,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['status' => ReviewStatus::Pending]);
    }

    public function forProduct(Product $product): static
    {
        return $this->state(fn (): array => [
            'product_id' => $product->id,
            'product_title' => $product->name,
            'product_public_id' => $product->public_id,
        ]);
    }
}
