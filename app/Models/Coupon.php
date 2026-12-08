<?php

namespace App\Models;

use App\Enums\CouponType;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'code',
    'description',
    'type',
    'value',
    'value_npr',
    'min_subtotal',
    'min_subtotal_npr',
    'max_uses',
    'max_uses_per_email',
    'used_count',
    'starts_at',
    'expires_at',
    'is_active',
])]
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'decimal:2',
            'value_npr' => 'decimal:2',
            'min_subtotal' => 'decimal:2',
            'min_subtotal_npr' => 'decimal:2',
            'max_uses' => 'integer',
            'max_uses_per_email' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'date',
            'expires_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function isFixed(): bool
    {
        return $this->type === CouponType::Fixed;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->endOfDay()->isPast();
    }

    public function isScheduled(): bool
    {
        return $this->starts_at !== null && $this->starts_at->startOfDay()->isFuture();
    }

    public function isExhausted(): bool
    {
        return $this->max_uses !== null && $this->used_count >= $this->max_uses;
    }

    /**
     * Whether the coupon can be redeemed right now. The cart subtotal is not
     * considered here; call meetsMinimum() with the subtotal for that.
     */
    public function isCurrentlyValid(): bool
    {
        return $this->is_active
            && ! $this->isExpired()
            && ! $this->isScheduled()
            && ! $this->isExhausted();
    }

    public function meetsMinimum(float|int|string $subtotalUsd): bool
    {
        if ($this->min_subtotal === null) {
            return true;
        }

        return (float) $subtotalUsd >= (float) $this->min_subtotal;
    }

    /**
     * The discount for a USD subtotal as a two-decimal string. Fixed coupons
     * never discount more than the subtotal.
     */
    public function discountFor(float|int|string $subtotalUsd): string
    {
        $subtotal = max(0.0, (float) $subtotalUsd);

        if ($this->isFixed()) {
            $discount = min($subtotal, max(0.0, (float) $this->value));
        } else {
            $discount = $subtotal * min(100.0, max(0.0, (float) $this->value)) / 100;
        }

        return number_format(round($discount, 2), 2, '.', '');
    }

    /**
     * A human readable validity state used by the admin badge.
     */
    public function validityState(): string
    {
        return match (true) {
            ! $this->is_active => 'disabled',
            $this->isExpired() => 'expired',
            $this->isScheduled() => 'scheduled',
            $this->isExhausted() => 'exhausted',
            default => 'active',
        };
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
