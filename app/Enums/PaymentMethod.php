<?php

namespace App\Enums;

/**
 * The payment options the public storefront offers. These are display
 * identifiers; the persisted provider is mapped by provider().
 */
enum PaymentMethod: string
{
    case Cod = 'cod';
    case Fonepay = 'fonepay';
    case Card = 'card';

    /**
     * The methods shoppers can choose today (listed by /bootstrap, accepted by POST /orders).
     * shortcut: hard-coded to cash on delivery; move to Store Settings once online payment ships.
     *
     * @return list<self>
     */
    public static function enabled(): array
    {
        return [self::Cod];
    }

    public function label(): string
    {
        return match ($this) {
            self::Cod => 'Cash on Delivery (Kathmandu Valley)',
            self::Fonepay => 'Bank Wire / Fonepay QR Transfer',
            self::Card => 'International Card Payment',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Cod => 'Pay in person after inspecting your handcrafted instrument upon arrival.',
            self::Fonepay => 'Direct settlement via Nepal QR, eSewa, Khalti, or SWIFT transfer.',
            self::Card => 'Pay securely by card.',
        };
    }

    public function provider(): PaymentProvider
    {
        return match ($this) {
            self::Cod => PaymentProvider::Cod,
            self::Fonepay => PaymentProvider::Fonepay,
            self::Card => PaymentProvider::Stripe,
        };
    }
}
