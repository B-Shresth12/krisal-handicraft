# Domain services for the future API

The admin is the only application in this repository. When the public
storefront API is written by hand, it should reuse the services below instead of
reimplementing money, numbering or stock logic. All services are plain classes
resolved from Laravel's container.

## CurrencyConverter

`App\Services\CurrencyConverter` is a memoized singleton. It is the only place
the USD to NPR rate is read. Never hardcode `135` in the API.

```php
use App\Services\CurrencyConverter;

$converter = app(CurrencyConverter::class);

$rate       = $converter->rate();                 // float, e.g. 135.0
$npr        = $converter->usdToNpr(49.99);        // int, whole rupees (half-up)
$usd        = $converter->nprToUsd(6750);         // float, 2 decimals
$formatted  = $converter->formattedRate();        // "135"
```

`usdToNpr()` returns an integer because NPR overrides are whole rupees.
`rate()` is cached until the Store settings rate is saved; `forgetRate()` clears
both the memoized value and the cache.

Effective NPR amounts always use the override first and the converter second:

```php
$effectivePrice    = $product->effective_price_npr;             // ?int
$effectiveCompare  = $product->effective_compare_at_price_npr;  // ?int
$shippingPrice     = $shippingMethod->effective_price_npr;      // ?int
$shippingFreeOver  = $shippingMethod->effective_free_threshold_npr; // ?int
$couponValue       = $coupon->effective_value_npr;              // ?int
```

## OrderReferenceGenerator

Allocate a reference inside the same transaction that creates the order:

```php
use App\Services\OrderReferenceGenerator;

$reference = app(OrderReferenceGenerator::class)->next();
// KRISAL-2026-00001
```

The generator opens its own nested transaction and locks the year's
`order_counters` row with `lockForUpdate()`. Repeated calls are unique even under
concurrency, and the counter starts over at `00001` for a new year. An optional
year argument (`next(2027)`) is available for imports and tests.

## StockService

Every stock change should go through `App\Services\StockService` so a
`stock_movements` row is always written. The service locks the product row,
refuses to take stock below zero with `App\Exceptions\InsufficientStockException`
and suppresses the Filament product observer to avoid duplicate movements.

```php
use App\Enums\StockMovementReason;
use App\Services\StockService;

$stock = app(StockService::class);

$stock->decrement($product, 2, $order);   // reason: order_placed
$stock->increment($product, 2, $order);   // reason: order_cancelled

$stock->adjust(
    product: $product,
    delta: -3,
    reason: StockMovementReason::Manual,
    note: 'Damaged in transit',
    userId: auth()->id(),
);
```

`decrement()` and `increment()` take an absolute quantity. `adjust()` takes a
signed delta. Each call returns the created `StockMovement`.

**Sizes are the stocked variants.** A product with sizes keeps its stock per
size; `products.stock_quantity` is then the sum of its sizes. Pass the size
(`adjust(..., size: $size)`, or a third element in an `adjustMany()` line) and
the service moves that size and the product total by the same delta, guarding
both against going below zero. The movement records `product_size_id`, and
`quantity_after` is the size's. A product without sizes is stocked on its own
row, as before. `orderLines($order, $sign)` builds the locked lines that
return or retake an order's items (cancellation, reopening). It skips items
whose product or size has since been deleted.

For many lines at once (checkout, cancellation) use `adjustMany()`: one guarded
`UPDATE` for all products and one bulk `INSERT` of movements, whatever the line
count. The caller must already hold the products' row locks (the movement's
`quantity_after` is computed from the loaded stock); the `WHERE` guard still
refuses any product that would go below zero with
`InsufficientStockException`. It bumps the catalog cache after commit.

```php
$stock->adjustMany([[$bowl, -2, $sixInch], [$statue, -1]], StockMovementReason::OrderPlaced, $order);
```

Any other write to catalog data that bypasses Eloquent events (query-builder
`update()`/`insert()`, raw SQL) must call `app(CatalogCache::class)->bump()`.

## Coupon::discountFor

`App\Models\Coupon` owns coupon maths. Check validity first, then ask for the
discount in USD. The result is a two-decimal string capped at the subtotal.

```php
if ($coupon && $coupon->isCurrentlyValid() && $subtotalUsd >= (float) ($coupon->min_subtotal ?? 0)) {
    $discountUsd = (float) $coupon->discountFor($subtotalUsd);
}
```

`discountFor()` does not increment `used_count`; the order writer should do that
once the order is committed.

## Placing an order

Order totals are snapshots written once. The admin never recalculates them.
Place the order, its items, the payment row and the stock movements in one
database transaction:

```php
use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Services\CurrencyConverter;
use App\Services\OrderReferenceGenerator;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;

$order = DB::transaction(function () use ($payload): Order {
    $converter = app(CurrencyConverter::class);
    $stock = app(StockService::class);
    $rate = $converter->rate();

    $customer = Customer::firstOrCreate(
        ['email' => strtolower($payload['email'])],
        ['name' => $payload['name'], 'phone' => $payload['phone'] ?? null, 'country' => $payload['country'] ?? null],
    );

    $lines = collect($payload['items'])->map(function (array $line): array {
        $product = Product::query()->findOrFail($line['product_id']);
        $quantity = (int) $line['quantity'];
        $unitUsd = (float) ($line['unit_price_usd'] ?? $product->price);

        return [
            'product' => $product,
            'quantity' => $quantity,
            'unit_usd' => $unitUsd,
            'line_usd' => round($unitUsd * $quantity, 2),
        ];
    });

    $subtotalUsd = round($lines->sum('line_usd'), 2);

    /** @var Coupon|null $coupon */
    $coupon = $payload['coupon_code'] ?? null
        ? Coupon::query()->where('code', strtoupper($payload['coupon_code']))->first()
        : null;

    if ($coupon && (! $coupon->isCurrentlyValid() || $subtotalUsd < (float) ($coupon->min_subtotal ?? 0))) {
        $coupon = null;
    }

    $discountUsd = $coupon
        ? (float) $coupon->discountFor($subtotalUsd)
        : 0.0;

    $shippingUsd = (float) ($payload['shipping_usd'] ?? 0);
    $taxUsd = (float) ($payload['tax_usd'] ?? 0);
    $totalUsd = round($subtotalUsd - $discountUsd + $shippingUsd + $taxUsd, 2);

    $npr = fn (float $usd): float => round($usd * $rate, 2);

    $order = Order::create([
        'reference' => app(OrderReferenceGenerator::class)->next(),
        'customer_id' => $customer->id,
        'coupon_id' => $coupon?->id,
        'coupon_code' => $coupon?->code,
        'shipping_method_id' => $payload['shipping_method_id'] ?? null,
        'shipping_method_name' => $payload['shipping_method_name'] ?? null,
        'status' => OrderStatus::Pending,
        'payment_status' => PaymentStatus::Pending,
        'payment_provider' => PaymentProvider::from($payload['payment_provider'] ?? 'cod'),
        'display_currency' => Currency::from($payload['display_currency'] ?? 'USD'),
        'exchange_rate' => $rate,
        'subtotal_usd' => $subtotalUsd,
        'subtotal_npr' => $npr($subtotalUsd),
        'discount_usd' => $discountUsd,
        'discount_npr' => $npr($discountUsd),
        'shipping_usd' => $shippingUsd,
        'shipping_npr' => $npr($shippingUsd),
        'tax_usd' => $taxUsd,
        'tax_npr' => $npr($taxUsd),
        'total_usd' => $totalUsd,
        'total_npr' => $npr($totalUsd),
        'shipping_address' => $payload['shipping_address'],
        'billing_address' => $payload['billing_address'] ?? null,
        'shipping_country' => $payload['shipping_address']['country'],
        'notes' => $payload['notes'] ?? null,
        'placed_at' => now(),
        'ip_address' => request()->ip(),
    ]);

    foreach ($lines as $line) {
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $line['product']->id,
            'product_public_id' => $line['product']->public_id,
            'product_name' => $line['product']->name,
            'color_name' => $line['color_name'] ?? null,
            'size_label' => $line['size_label'] ?? null,
            'quantity' => $line['quantity'],
            'unit_price_usd' => $line['unit_usd'],
            'unit_price_npr' => $npr($line['unit_usd']),
            'line_total_usd' => $line['line_usd'],
            'line_total_npr' => $npr($line['line_usd']),
        ]);

        $stock->decrement($line['product'], $line['quantity'], $order);
    }

    Payment::create([
        'order_id' => $order->id,
        'provider' => $order->payment_provider,
        'status' => PaymentStatus::Pending,
        'amount_usd' => $totalUsd,
        'amount_npr' => $npr($totalUsd),
        'transaction_reference' => null,
        'payload' => null,
        'paid_at' => null,
    ]);

    $coupon?->increment('used_count');

    return $order;
});
```

Cancelling an order should mirror the same rules as the admin: lock the order,
do nothing when the status is already `cancelled`, set
`OrderStatus::Cancelled`, and call `StockService::increment()` once per item.

## Status enums

- `OrderStatus`: `pending`, `processing`, `shipped`, `delivered`, `cancelled`;
  staff can move an order to any of them.
- `PaymentStatus`: `pending`, `paid`, `failed`, `refunded`.
- `PaymentProvider`: `cod`, `fonepay`, `esewa`, `khalti`, `stripe`, `bank_transfer`.
- `StockMovementReason`: `manual`, `order_placed`, `order_cancelled`, `import`.

Every enum exposes `label()` for UI text where relevant, and the order status
exposes a Filament badge `color()`.

## Safety rules

- Never store card numbers, CVVs or other raw payment credentials. Only keep
  non-sensitive gateway responses in `payments.payload`.
- Never recompute an existing order's totals; they are historical snapshots.
- Never call `migrate:fresh`, `migrate:refresh`, `migrate:reset` or `db:wipe` on
  the working database.
- Do not add `/api` routes to this repository; the owner writes the API
  separately using these services.
