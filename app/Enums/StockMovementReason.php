<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StockMovementReason: string implements HasColor, HasLabel
{
    case Manual = 'manual';
    case OrderPlaced = 'order_placed';
    case OrderCancelled = 'order_cancelled';
    case Import = 'import';

    public function label(): string
    {
        return $this->getLabel();
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Manual => 'Manual adjustment',
            self::OrderPlaced => 'Order placed',
            self::OrderCancelled => 'Order cancelled',
            self::Import => 'Import',
        };
    }

    public function color(): string
    {
        return $this->getColor();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Manual => 'info',
            self::OrderPlaced => 'warning',
            self::OrderCancelled => 'success',
            self::Import => 'gray',
        };
    }
}
