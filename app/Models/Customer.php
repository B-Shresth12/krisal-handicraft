<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Notifications\CustomerResetPassword;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;

/**
 * A storefront shopper. Separate from staff `User`s: it authenticates only
 * through the `customer` Sanctum guard and never implements FilamentUser,
 * so it cannot open the admin panel. A null password marks a guest row.
 */
#[Fillable(['name', 'email', 'phone', 'country'])]
#[Hidden(['password', 'remember_token'])]
class Customer extends Authenticatable
{
    /** @use HasFactory<CustomerFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isGuest(): bool
    {
        return $this->password === null;
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new CustomerResetPassword($token));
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
