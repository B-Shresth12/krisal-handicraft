<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ReviewSource: string implements HasColor, HasLabel
{
    case Etsy = 'etsy';
    case Storefront = 'storefront';

    public function getLabel(): string
    {
        return match ($this) {
            self::Etsy => 'Etsy',
            self::Storefront => 'Storefront',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Etsy => 'warning',
            self::Storefront => 'info',
        };
    }
}
