<?php

namespace App\Enums;

enum StockStatus: string
{
    case InStock = 'in_stock';
    case LowStock = 'low_stock';
    case OutOfStock = 'out_of_stock';

    public static function forQuantity(int $quantity): self
    {
        return match (true) {
            $quantity <= 0 => self::OutOfStock,
            $quantity <= (int) config('shop.low_stock_threshold', 2) => self::LowStock,
            default => self::InStock,
        };
    }
}
