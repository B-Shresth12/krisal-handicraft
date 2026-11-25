<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubscriberSource: string implements HasColor, HasLabel
{
    case Home = 'home';
    case Footer = 'footer';
    case Admin = 'admin';

    public function getLabel(): string
    {
        return match ($this) {
            self::Home => 'Home page',
            self::Footer => 'Footer',
            self::Admin => 'Admin',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Home => 'info',
            self::Footer => 'gray',
            self::Admin => 'success',
        };
    }
}
