<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['token', 'customer_id', 'coupon_code', 'delivery_method', 'country', 'last_activity_at'])]
class Cart extends Model
{
    public const MAX_LINE_QUANTITY = 99;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
