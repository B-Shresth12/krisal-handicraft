<?php

namespace Database\Factories;

use App\Enums\CouponType;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    protected $model = Coupon::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Str::upper(fake()->unique()->bothify('????##??')),
            'description' => fake()->sentence(),
            'type' => CouponType::Percent,
            'value' => 10,
            'value_npr' => null,
            'min_subtotal' => null,
            'min_subtotal_npr' => null,
            'max_uses' => null,
            'max_uses_per_email' => null,
            'used_count' => 0,
            'starts_at' => null,
            'expires_at' => null,
            'is_active' => true,
        ];
    }

    public function fixed(float $value = 50): static
    {
        return $this->state(fn (): array => [
            'type' => CouponType::Fixed,
            'value' => $value,
            'value_npr' => (int) round($value * 135),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'expires_at' => now()->subDay(),
        ]);
    }
}
