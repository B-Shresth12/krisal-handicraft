<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'reference',
    'idempotency_key',
    'customer_id',
    'coupon_id',
    'coupon_code',
    'shipping_method_id',
    'shipping_method_name',
    'shipping_method_snapshot',
    'status',
    'payment_status',
    'payment_provider',
    'display_currency',
    'exchange_rate',
    'subtotal_usd',
    'subtotal_npr',
    'discount_usd',
    'discount_npr',
    'shipping_usd',
    'shipping_npr',
    'tax_usd',
    'tax_npr',
    'total_usd',
    'total_npr',
    'shipping_address',
    'billing_address',
    'shipping_country',
    'notes',
    'placed_at',
    'ip_address',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'payment_provider' => PaymentProvider::class,
            'display_currency' => Currency::class,
            'exchange_rate' => 'decimal:4',
            'subtotal_usd' => 'decimal:2',
            'subtotal_npr' => 'decimal:2',
            'discount_usd' => 'decimal:2',
            'discount_npr' => 'decimal:2',
            'shipping_usd' => 'decimal:2',
            'shipping_npr' => 'decimal:2',
            'tax_usd' => 'decimal:2',
            'tax_npr' => 'decimal:2',
            'total_usd' => 'decimal:2',
            'total_npr' => 'decimal:2',
            'shipping_address' => 'array',
            'billing_address' => 'array',
            'shipping_method_snapshot' => 'array',
            'placed_at' => 'datetime',
        ];
    }

    /**
     * Customers may cancel only before payment and fulfilment start.
     */
    public function canBeCancelled(): bool
    {
        return $this->status === OrderStatus::Pending && $this->payment_status === PaymentStatus::Pending;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->where('status', '!=', OrderStatus::Cancelled->value);
    }
}
