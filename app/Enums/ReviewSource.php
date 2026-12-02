<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ReviewSource: string implements HasColor, HasLabel
{
    case Imported = 'imported';
    case Storefront = 'storefront';

    public function getLabel(): string
    {
        return match ($this) {
            self::Imported => 'Imported',
            self::Storefront => 'Storefront',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Imported => 'warning',
            self::Storefront => 'info',
        };
    }
}
