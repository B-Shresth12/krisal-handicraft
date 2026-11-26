<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentProvider: string implements HasColor, HasLabel
{
    case Cod = 'cod';
    case Fonepay = 'fonepay';
    case Esewa = 'esewa';
    case Khalti = 'khalti';
    case Stripe = 'stripe';

    public function label(): string
    {
        return $this->getLabel();
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Cod => 'Cash on delivery',
            self::Fonepay => 'Fonepay',
            self::Esewa => 'eSewa',
            self::Khalti => 'Khalti',
            self::Stripe => 'Stripe',
        };
    }

    public function color(): string
    {
        return $this->getColor();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Cod => 'gray',
            self::Fonepay => 'danger',
            self::Esewa => 'success',
            self::Khalti => 'info',
            self::Stripe => 'primary',
        };
    }
}
