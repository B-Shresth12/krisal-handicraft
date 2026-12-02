<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderCancelled;
use App\Exceptions\ApiConflictException;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Customer self-service cancellation: only while both the order and its
 * payment are still pending. Stock, coupon usage and open payments are
 * unwound in the same transaction as the status change.
 */
class OrderCancellationService
{
    public function __construct(private readonly StockService $stock) {}

    public function cancel(Order $order): Order
    {
        $order = DB::transaction(function () use ($order): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canBeCancelled()) {
                throw new ApiConflictException([], 'order_not_cancellable', 'This order can no longer be cancelled.');
            }

            $locked->update(['status' => OrderStatus::Cancelled]);

            $items = $locked->items()->whereNotNull('product_id')->get();
            $products = Product::withTrashed()->whereIn('id', $items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($items as $item) {
                $product = $products->get($item->product_id);

                if ($product !== null) {
                    $this->stock->increment($product, (int) $item->quantity, $locked);
                }
            }

            if ($locked->coupon_id !== null) {
                Coupon::query()->whereKey($locked->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
            }

            $locked->payments()
                ->where('status', PaymentStatus::Pending->value)
                ->update(['status' => PaymentStatus::Failed->value, 'failure_reason' => 'order cancelled']);

            return $locked;
        });

        OrderCancelled::dispatch($order);

        return $order;
    }
}
