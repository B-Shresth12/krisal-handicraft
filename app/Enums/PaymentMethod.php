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
    case BankTransfer = 'bank_transfer';

    /**
     * The methods shoppers can choose today (listed by /bootstrap, accepted by POST /orders).
     * shortcut: hard-coded to cash on delivery (Nepal) and bank transfer (abroad); move to Store Settings once online payment ships.
     *
     * @return list<self>
     */
    public static function enabled(): array
    {
        return [self::Cod, self::BankTransfer];
    }

    /** Cash is only collected inside Nepal; every other country pays by bank transfer. */
    public function region(): string
    {
        return $this === self::Cod ? 'nepal' : 'international';
    }

    public function serves(string $countryIso): bool
    {
        return ($this->region() === 'nepal') === ($countryIso === 'NP');
    }

    public function label(): string
    {
        return match ($this) {
            self::Cod => 'Cash on Delivery',
            self::Fonepay => 'Bank Wire / Fonepay QR Transfer',
            self::Card => 'International Card Payment',
            self::BankTransfer => 'International Bank Transfer',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Cod => 'Pay in person after inspecting your handcrafted instrument upon arrival.',
            self::Fonepay => 'Direct settlement via Nepal QR, eSewa, Khalti, or SWIFT transfer.',
            self::Card => 'Pay securely by card.',
            self::BankTransfer => 'We email you the bank details once we have confirmed your order. Nothing to pay now.',
        };
    }

    public function provider(): PaymentProvider
    {
        return match ($this) {
            self::Cod => PaymentProvider::Cod,
            self::Fonepay => PaymentProvider::Fonepay,
            self::Card => PaymentProvider::Stripe,
            self::BankTransfer => PaymentProvider::BankTransfer,
        };
    }
}
