<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'email', 'phone', 'country'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Emails are always stored lowercased so guest checkout can match a
     * returning customer reliably.
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => filled($value)
            ? mb_strtolower(trim($value))
            : null);
    }

    /**
     * Total USD spent on all orders that were not cancelled. When the value is
     * eager loaded with withSum() the extra query is skipped.
     */
    protected function lifetimeSpendUsd(): Attribute
    {
        return Attribute::get(function (): float {
            if (array_key_exists('orders_sum_total_usd', $this->attributes)) {
                return (float) ($this->attributes['orders_sum_total_usd'] ?? 0);
            }

            return (float) $this->orders()
                ->where('status', '!=', OrderStatus::Cancelled->value)
                ->sum('total_usd');
        });
    }
}
