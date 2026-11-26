<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public static function forProduct(string $product, int $available, int $requested): self
    {
        return new self(sprintf(
            'Cannot remove %d units from %s: only %d in stock.',
            $requested,
            $product,
            $available,
        ));
    }
}
