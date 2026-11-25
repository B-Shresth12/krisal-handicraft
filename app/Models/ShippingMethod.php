<?php

namespace App\Models;

use App\Services\CurrencyConverter;
use Database\Factories\ShippingMethodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'shipping_zone_id',
    'code',
    'name',
    'delivery_time',
    'price',
    'price_npr',
    'free_threshold',
    'free_threshold_npr',
    'sort_order',
    'is_active',
])]
class ShippingMethod extends Model
{
    /** @use HasFactory<ShippingMethodFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'price_npr' => 'decimal:2',
            'free_threshold' => 'decimal:2',
            'free_threshold_npr' => 'decimal:2',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }

    /**
     * NPR is an override; the effective amount is the override or the USD
     * amount converted at the configured rate.
     */
    protected function effectivePriceNpr(): Attribute
    {
        return Attribute::get(fn (): int => $this->hasPriceNprOverride()
            ? (int) round((float) $this->price_npr)
            : (app(CurrencyConverter::class)->usdToNpr($this->price) ?? 0));
    }

    /**
     * The effective NPR free-shipping threshold, or null when there is none.
     */
    protected function effectiveFreeThresholdNpr(): Attribute
    {
        return Attribute::get(function (): ?int {
            if ($this->hasFreeThresholdNprOverride()) {
                return (int) round((float) $this->free_threshold_npr);
            }

            if ($this->free_threshold === null) {
                return null;
            }

            return app(CurrencyConverter::class)->usdToNpr($this->free_threshold);
        });
    }

    public function hasPriceNprOverride(): bool
    {
        return $this->price_npr !== null;
    }

    public function hasFreeThresholdNprOverride(): bool
    {
        return $this->free_threshold_npr !== null;
    }
}
