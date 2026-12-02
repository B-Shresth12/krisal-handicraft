<?php

namespace App\Services;

use App\Enums\StockMovementReason;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class StockService
{
    /**
     * Set while this service writes stock so the product observer does not log
     * a second, duplicate movement.
     */
    private static bool $observerSuppressed = false;

    public static function isObserverSuppressed(): bool
    {
        return self::$observerSuppressed;
    }

    public function decrement(Product $product, int $quantity, ?Order $order = null): StockMovement
    {
        $quantity = abs($quantity);

        return $this->adjust(
            product: $product,
            delta: -$quantity,
            reason: $order ? StockMovementReason::OrderPlaced : StockMovementReason::Manual,
            order: $order,
        );
    }

    public function increment(Product $product, int $quantity, ?Order $order = null): StockMovement
    {
        $quantity = abs($quantity);

        return $this->adjust(
            product: $product,
            delta: $quantity,
            reason: $order ? StockMovementReason::OrderCancelled : StockMovementReason::Manual,
            order: $order,
        );
    }

    /**
     * Apply a signed delta in a transaction. Decrements that would take the
     * stock below zero are refused and no movement is written.
     */
    public function adjust(
        Product $product,
        int $delta,
        StockMovementReason $reason = StockMovementReason::Manual,
        ?string $note = null,
        ?Order $order = null,
        ?int $userId = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $delta, $reason, $note, $order, $userId): StockMovement {
            /** @var Product $locked */
            $locked = Product::query()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $before = (int) $locked->stock_quantity;
            $after = $before + $delta;

            if ($after < 0) {
                throw InsufficientStockException::forProduct(
                    product: $locked->name,
                    available: $before,
                    requested: abs($delta),
                );
            }

            self::$observerSuppressed = true;

            try {
                $locked->update(['stock_quantity' => $after]);
            } finally {
                self::$observerSuppressed = false;
            }

            // Keep the caller's instance consistent for subsequent reads.
            $product->setAttribute('stock_quantity', $after);
            $product->syncOriginalAttribute('stock_quantity');

            return StockMovement::create([
                'product_id' => $locked->getKey(),
                'delta' => $delta,
                'quantity_after' => $after,
                'reason' => $reason,
                'order_id' => $order?->getKey(),
                'user_id' => $userId ?? auth('web')->id(), // staff only; never a customer id
                'note' => $note,
            ]);
        });
    }
}
