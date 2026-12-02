<?php

namespace App\Observers;

use App\Enums\StockMovementReason;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;

class ProductObserver
{
    /**
     * Record manual stock edits made in the admin. Changes applied through the
     * StockService are skipped because that service writes its own movement.
     */
    public function updated(Product $product): void
    {
        if (! $product->wasChanged('stock_quantity')) {
            return;
        }

        if (StockService::isObserverSuppressed()) {
            return;
        }

        $after = (int) $product->stock_quantity;
        $before = (int) $product->getOriginal('stock_quantity');

        StockMovement::create([
            'product_id' => $product->getKey(),
            'delta' => $after - $before,
            'quantity_after' => $after,
            'reason' => StockMovementReason::Manual,
            'user_id' => auth('web')->id(), // staff only; never a customer id
        ]);
    }
}
