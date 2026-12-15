<?php

namespace App\Services;

use App\Enums\StockMovementReason;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductSize;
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
     * The stock lines that return (sign 1) or take back (sign -1) an order's
     * items, with their products and sizes locked. Items whose product or
     * size has since been deleted are skipped.
     *
     * @return array<int, array{0: Product, 1: int, 2: ProductSize|null}>
     */
    public function orderLines(Order $order, int $sign): array
    {
        $items = $order->items()->whereNotNull('product_id')->get();
        $products = Product::withTrashed()->whereIn('id', $items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $sizes = ProductSize::query()->whereIn('id', $items->pluck('product_size_id')->filter())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return $items
            ->filter(fn (OrderItem $item): bool => $products->has($item->product_id)
                && ($item->size_label === null || $sizes->has($item->product_size_id)))
            ->map(fn (OrderItem $item): array => [
                $products->get($item->product_id),
                $sign * (int) $item->quantity,
                $item->size_label === null ? null : $sizes->get($item->product_size_id),
            ])
            ->values()
            ->all();
    }

    /**
     * Apply many signed deltas at once: one guarded UPDATE for all sizes, one
     * for all products and one INSERT for all movements, whatever the line
     * count. A line with a size moves that size and its product's total by the
     * same delta. The caller must hold the products' row locks (checkout and
     * cancellation do), because each movement's quantity_after is computed
     * from the loaded stock. The WHERE guards still refuse any product or size
     * that would go below zero.
     *
     * @param  array<int, array{0: Product, 1: int, 2?: ProductSize|null}>  $lines  [product, signed delta, size]
     */
    public function adjustMany(array $lines, StockMovementReason $reason, ?Order $order = null): void
    {
        $lines = array_values(array_filter($lines, fn (array $line): bool => $line[1] !== 0));

        if ($lines === []) {
            return;
        }

        $totals = [];
        $sizeTotals = [];

        foreach ($lines as $line) {
            [$product, $delta] = $line;
            $totals[$product->getKey()] = ($totals[$product->getKey()] ?? 0) + $delta;

            if (($size = $line[2] ?? null) !== null) {
                $sizeTotals[$size->getKey()] = ($sizeTotals[$size->getKey()] ?? 0) + $delta;
            }
        }

        DB::transaction(function () use ($lines, $totals, $sizeTotals, $reason, $order): void {
            $sizeTotals = array_filter($sizeTotals);

            if (! $this->guardedUpdate('product_sizes', $sizeTotals)) {
                $short = ProductSize::query()->with('product:id,name')->whereKey(array_keys($sizeTotals))->get()
                    ->first(fn (ProductSize $size): bool => (int) $size->stock_quantity + $sizeTotals[$size->getKey()] < 0);

                throw InsufficientStockException::forProduct(
                    product: trim($short?->product?->name.' ('.$short?->label.')'),
                    available: (int) $short?->stock_quantity,
                    requested: abs((int) ($sizeTotals[$short?->getKey()] ?? 0)),
                );
            }

            $totals = array_filter($totals);

            if (! $this->guardedUpdate('products', $totals)) {
                $short = Product::query()->withTrashed()->whereKey(array_keys($totals))->get()
                    ->first(fn (Product $product): bool => (int) $product->stock_quantity + $totals[$product->getKey()] < 0);

                throw InsufficientStockException::forProduct(
                    product: (string) $short?->name,
                    available: (int) $short?->stock_quantity,
                    requested: abs((int) ($totals[$short?->getKey()] ?? 0)),
                );
            }

            $now = now();
            $userId = auth('web')->id(); // staff only; never a customer id
            $running = [];
            $runningSizes = [];
            $rows = [];

            foreach ($lines as $line) {
                [$product, $delta] = $line;
                $size = $line[2] ?? null;
                $id = $product->getKey();
                $running[$id] = ($running[$id] ?? (int) $product->stock_quantity) + $delta;

                if ($size !== null) {
                    $runningSizes[$size->getKey()] = ($runningSizes[$size->getKey()] ?? (int) $size->stock_quantity) + $delta;
                }

                $rows[] = [
                    'product_id' => $id,
                    'product_size_id' => $size?->getKey(),
                    'delta' => $delta,
                    'quantity_after' => $size === null ? $running[$id] : $runningSizes[$size->getKey()],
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
            foreach ($lines as $line) {
                $line[0]->setAttribute('stock_quantity', $running[$line[0]->getKey()]);
                $line[0]->syncOriginalAttribute('stock_quantity');

                if (($size = $line[2] ?? null) !== null) {
                    $size->setAttribute('stock_quantity', $runningSizes[$size->getKey()]);
                    $size->syncOriginalAttribute('stock_quantity');
                }
            }
        });
    }

    /**
     * Add each id's delta to its stock_quantity in one UPDATE, refusing all of
     * them if any would go below zero (or does not exist).
     *
     * @param  array<int, int>  $totals  id => signed delta
     */
    private function guardedUpdate(string $table, array $totals): bool
    {
        if ($totals === []) {
            return true;
        }

        $case = 'case id'.str_repeat(' when ? then ?', count($totals)).' end';
        $caseBindings = [];

        foreach ($totals as $id => $delta) {
            array_push($caseBindings, $id, $delta);
        }

        $ids = array_keys($totals);
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        $affected = DB::update(
            "update {$table} set stock_quantity = stock_quantity + ({$case}), updated_at = ? where id in ({$placeholders}) and stock_quantity + ({$case}) >= 0",
            [...$caseBindings, now(), ...$ids, ...$caseBindings],
        );

        return $affected === count($totals);
    }

    /**
     * Apply a signed delta in a transaction, to the size when one is given
     * (and its product's total by the same amount). Decrements that would
     * take the stock below zero are refused and no movement is written.
     */
    public function adjust(
        Product $product,
        int $delta,
        StockMovementReason $reason = StockMovementReason::Manual,
        ?string $note = null,
        ?Order $order = null,
        ?int $userId = null,
        ?ProductSize $size = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $delta, $reason, $note, $order, $userId, $size): StockMovement {
            /** @var Product $locked */
            $locked = Product::query()
                ->withTrashed()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedSize = $size === null ? null : ProductSize::query()
                ->where('product_id', $locked->getKey())
                ->whereKey($size->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $before = (int) ($lockedSize ?? $locked)->stock_quantity;
            $after = $before + $delta;

            if ($after < 0) {
                throw InsufficientStockException::forProduct(
                    product: $lockedSize === null ? $locked->name : "{$locked->name} ({$lockedSize->label})",
                    available: $before,
                    requested: abs($delta),
                );
            }

            self::$observerSuppressed = true;

            try {
                $lockedSize?->update(['stock_quantity' => $after]);
                $locked->update(['stock_quantity' => (int) $locked->stock_quantity + $delta]);
            } finally {
                self::$observerSuppressed = false;
            }

            // Keep the caller's instances consistent for subsequent reads.
            $product->setAttribute('stock_quantity', $locked->stock_quantity);
            $product->syncOriginalAttribute('stock_quantity');
            $size?->setAttribute('stock_quantity', $after);
            $size?->syncOriginalAttribute('stock_quantity');

            return StockMovement::create([
                'product_id' => $locked->getKey(),
                'product_size_id' => $lockedSize?->getKey(),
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
