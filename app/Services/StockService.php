<?php

namespace App\Services;

use App\Enums\StockMovementReason;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\CatalogCache;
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
     * Apply many signed deltas at once: one guarded UPDATE for all products and
     * one INSERT for all movements, whatever the line count. The caller must
     * hold the products' row locks (checkout and cancellation do), because
     * each movement's quantity_after is computed from the loaded stock. The
     * WHERE guard still refuses any product that would go below zero.
     *
     * @param  array<int, array{0: Product, 1: int}>  $lines  [product, signed delta]
     */
    public function adjustMany(array $lines, StockMovementReason $reason, ?Order $order = null): void
    {
        $lines = array_values(array_filter($lines, fn (array $line): bool => $line[1] !== 0));

        if ($lines === []) {
            return;
        }

        $totals = [];

        foreach ($lines as [$product, $delta]) {
            $totals[$product->getKey()] = ($totals[$product->getKey()] ?? 0) + $delta;
        }

        $totals = array_filter($totals);

        DB::transaction(function () use ($lines, $totals, $reason, $order): void {
            if ($totals !== []) {
                $case = 'case id'.str_repeat(' when ? then ?', count($totals)).' end';
                $caseBindings = [];

                foreach ($totals as $id => $delta) {
                    array_push($caseBindings, $id, $delta);
                }

                $ids = array_keys($totals);
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));

                $affected = DB::update(
                    "update products set stock_quantity = stock_quantity + ({$case}), updated_at = ? where id in ({$placeholders}) and stock_quantity + ({$case}) >= 0",
                    [...$caseBindings, now(), ...$ids, ...$caseBindings],
                );

                if ($affected !== count($totals)) {
                    $short = Product::query()->withTrashed()->whereKey($ids)->get()
                        ->first(fn (Product $product): bool => (int) $product->stock_quantity + $totals[$product->getKey()] < 0);

                    throw InsufficientStockException::forProduct(
                        product: (string) $short?->name,
                        available: (int) $short?->stock_quantity,
                        requested: abs((int) ($totals[$short?->getKey()] ?? 0)),
                    );
                }
            }

            $now = now();
            $userId = auth('web')->id(); // staff only; never a customer id
            $running = [];
            $rows = [];

            foreach ($lines as [$product, $delta]) {
                $id = $product->getKey();
                $running[$id] = ($running[$id] ?? (int) $product->stock_quantity) + $delta;

                $rows[] = [
                    'product_id' => $id,
                    'delta' => $delta,
                    'quantity_after' => $running[$id],
                    'reason' => $reason->value,
                    'order_id' => $order?->getKey(),
                    'user_id' => $userId,
                    'note' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            StockMovement::query()->insert($rows);

            // Stock is shown in the catalog; this write bypasses model events.
            app(CatalogCache::class)->bump();

            // Keep the callers' instances consistent for later reads.
            foreach ($lines as [$product]) {
                $product->setAttribute('stock_quantity', $running[$product->getKey()]);
                $product->syncOriginalAttribute('stock_quantity');
            }
        });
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
