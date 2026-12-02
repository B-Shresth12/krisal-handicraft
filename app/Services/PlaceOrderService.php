<?php

namespace App\Services;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementReason;
use App\Exceptions\ApiConflictException;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates an order from validated checkout input. Everything happens inside
 * one transaction: products are locked in id order, prices are recomputed,
 * coupon usage is re-checked, stock is decremented and the reference is
 * allocated. An optional idempotency key makes retries safe.
 */
class PlaceOrderService
{
    public function __construct(
        private readonly OrderPricingService $pricing,
        private readonly ShippingResolver $shipping,
        private readonly StockService $stock,
        private readonly OrderReferenceGenerator $references,
        private readonly CurrencyConverter $converter,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{order: Order, created: bool}
     */
    public function place(
        array $data,
        ?string $idempotencyKey = null,
        ?string $ip = null,
        ?Customer $customer = null,
        ?Cart $cart = null,
    ): array {
        $idempotencyKey = filled($idempotencyKey) ? $idempotencyKey : null;

        if ($idempotencyKey !== null) {
            $existing = Order::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return ['order' => $existing, 'created' => false];
            }
        }

        try {
            $order = DB::transaction(
                fn (): Order => $this->create($data, $idempotencyKey, $ip, $customer, $cart),
                3,
            );
        } catch (QueryException $exception) {
            // A concurrent request may have won the idempotency race.
            if ($idempotencyKey !== null) {
                $existing = Order::query()->where('idempotency_key', $idempotencyKey)->first();

                if ($existing !== null) {
                    return ['order' => $existing, 'created' => false];
                }
            }

            throw $exception;
        }

        return ['order' => $order, 'created' => true];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(array $data, ?string $idempotencyKey, ?string $ip, ?Customer $owner, ?Cart $cart): Order
    {
        $lines = $this->lines($data['items']);

        /** @var Collection<string, Product> $locked */
        $locked = Product::query()
            ->withTrashed()
            ->with(['colors', 'sizes'])
            ->whereIn('public_id', array_column($lines, 'productId'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('public_id');

        $available = $locked->filter(
            fn (Product $product): bool => ! $product->trashed() && $product->is_active,
        );

        $issues = $this->pricing->validateLines($lines, $available);

        if ($issues !== []) {
            throw new ApiConflictException(
                $issues,
                OrderPricingService::conflictCode((string) $issues[0]['code']),
            );
        }

        $quote = $this->pricing->quote([
            'items' => $lines,
            'couponCode' => $data['couponCode'] ?? null,
            'deliveryMethod' => $data['deliveryMethod'] ?? null,
            'country' => $data['shippingAddress']['country'] ?? null,
        ]);

        if ($quote['issues'] !== []) {
            throw new ApiConflictException(
                $quote['issues'],
                OrderPricingService::conflictCode((string) $quote['issues'][0]['code']),
            );
        }

        $coupon = $this->lockCoupon($data['couponCode'] ?? null, $quote);

        $paymentMethod = PaymentMethod::from($data['paymentMethod']);
        $currency = Currency::from($data['currency']);

        $iso = $this->shipping->isoCode($data['shippingAddress']['country']);

        if ($iso === null) {
            throw ValidationException::withMessages([
                'shippingAddress.country' => 'The selected country is not recognised.',
            ]);
        }

        $method = $this->shipping->method(
            $data['shippingAddress']['country'],
            filled($data['deliveryMethod'] ?? null)
                ? $data['deliveryMethod']
                : OrderPricingService::DEFAULT_DELIVERY_METHOD,
        );

        // A signed-in shopper owns the order; guests are matched by email.
        $customer = $owner ?? $this->upsertCustomer($data['shippingAddress'], $iso);

        $shippingAddress = $this->shippingAddress($data['shippingAddress']);
        $billingAddress = $this->billingAddress($data, $shippingAddress);

        $order = Order::query()->create([
            'reference' => $this->references->next(),
            'idempotency_key' => $idempotencyKey,
            'customer_id' => $customer->getKey(),
            'coupon_id' => $coupon?->getKey(),
            'coupon_code' => $coupon?->code,
            'shipping_method_id' => $method?->getKey(),
            'shipping_method_name' => $method?->name,
            'shipping_method_snapshot' => $quote['totals']['shippingMethod'],
            'status' => OrderStatus::Pending,
            'payment_status' => PaymentStatus::Pending,
            'payment_provider' => $paymentMethod->provider(),
            'display_currency' => $currency,
            'exchange_rate' => $this->converter->rate(),
            'subtotal_usd' => $quote['totals']['subtotal'],
            'subtotal_npr' => $quote['totalsNpr']['subtotal'],
            'discount_usd' => $quote['totals']['discount'],
            'discount_npr' => $quote['totalsNpr']['discount'],
            'shipping_usd' => $quote['totals']['shipping'],
            'shipping_npr' => $quote['totalsNpr']['shipping'],
            'tax_usd' => 0,
            'tax_npr' => 0,
            'total_usd' => $quote['totals']['total'],
            'total_npr' => $quote['totalsNpr']['total'],
            'shipping_address' => $shippingAddress,
            'billing_address' => $billingAddress,
            'shipping_country' => $iso,
            'notes' => $shippingAddress['orderNotes'] ?? null,
            'placed_at' => now(),
            'ip_address' => $ip,
        ]);

        $now = now();
        $itemRows = [];
        $stockLines = [];

        foreach ($quote['items'] as $item) {
            /** @var Product $product */
            $product = $available->get($item['productId']);

            $itemRows[] = [
                'order_id' => $order->getKey(),
                'product_id' => $product->getKey(),
                'product_public_id' => $item['productId'],
                'product_name' => $item['product']['name'],
                'color_name' => $item['color'] !== '' ? $item['color'] : null,
                'size_label' => $item['size'] !== '' ? $item['size'] : null,
                'quantity' => $item['quantity'],
                'unit_price_usd' => $item['price'],
                'unit_price_npr' => $item['priceNpr'],
                'line_total_usd' => $item['lineTotal'],
                'line_total_npr' => $item['lineTotalNpr'],
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $stockLines[] = [$product, -abs((int) $item['quantity'])];
        }

        // One INSERT and one guarded stock UPDATE, whatever the line count.
        OrderItem::query()->insert($itemRows);
        $this->stock->adjustMany($stockLines, StockMovementReason::OrderPlaced, $order);

        $order->payments()->create([
            'provider' => $paymentMethod->provider(),
            'status' => PaymentStatus::Pending,
            'amount_usd' => $quote['totals']['total'],
            'amount_npr' => $quote['totalsNpr']['total'],
            'transaction_reference' => null,
            'payload' => null,
            'paid_at' => null,
        ]);

        if ($coupon !== null) {
            $coupon->increment('used_count');
        }

        // Cleared in the same transaction, so a failed checkout keeps the cart.
        if ($cart !== null) {
            $cart->items()->delete();
            $cart->forceFill(['coupon_code' => null])->save();
        }

        return $order;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function lines(array $items): array
    {
        return array_map(function (array $item): array {
            $productId = (string) $item['productId'];
            $color = trim((string) ($item['color'] ?? ''));
            $size = trim((string) ($item['size'] ?? ''));

            return [
                'lineId' => OrderPricingService::lineId($productId, $color, $size),
                'productId' => $productId,
                'color' => $color,
                'size' => $size,
                'quantity' => (int) $item['quantity'],
                'addedAt' => 0,
            ];
        }, $items);
    }

    /**
     * @param  array<string, mixed>  $quote
     */
    private function lockCoupon(mixed $couponCode, array $quote): ?Coupon
    {
        $couponCode = is_string($couponCode) ? trim($couponCode) : '';

        if ($couponCode === '') {
            return null;
        }

        $coupon = Coupon::query()
            ->where('code', mb_strtoupper($couponCode)) // stored upper-case (CouponForm)
            ->lockForUpdate()
            ->first();

        if ($quote['coupon'] === null || $coupon === null || ! $coupon->isCurrentlyValid()) {
            throw ValidationException::withMessages([
                'couponCode' => $quote['couponError'] ?? 'Invalid or expired coupon code.',
            ]);
        }

        if (! $coupon->meetsMinimum($quote['totals']['subtotal'])) {
            throw ValidationException::withMessages([
                'couponCode' => sprintf(
                    'This coupon requires a minimum order of $%s.',
                    number_format((float) $coupon->min_subtotal, 2),
                ),
            ]);
        }

        return $coupon;
    }

    /**
     * @param  array<string, mixed>  $address
     */
    private function upsertCustomer(array $address, string $iso): Customer
    {
        $customer = Customer::query()->firstOrNew([
            'email' => mb_strtolower(trim((string) $address['email'])),
        ]);

        $customer->name = $address['fullName'];
        $customer->phone = $address['phone'];
        $customer->country = $iso;
        $customer->save();

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function shippingAddress(array $address): array
    {
        $shipping = [
            'fullName' => $address['fullName'],
            'email' => $address['email'],
            'phone' => $address['phone'],
            'address' => $address['address'],
            'city' => $address['city'],
            'province' => $address['province'],
            'postalCode' => $address['postalCode'],
            'country' => $address['country'],
        ];

        if (filled($address['orderNotes'] ?? null)) {
            $shipping['orderNotes'] = $address['orderNotes'];
        }

        return $shipping;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $shipping
     * @return array<string, mixed>
     */
    private function billingAddress(array $data, array $shipping): array
    {
        if (($data['useShippingForBilling'] ?? true) === true) {
            return [
                'fullName' => $shipping['fullName'],
                'address' => $shipping['address'],
                'city' => $shipping['city'],
                'province' => $shipping['province'],
                'postalCode' => $shipping['postalCode'],
                'country' => $shipping['country'],
            ];
        }

        $billing = $data['billingAddress'] ?? [];

        return array_filter([
            'fullName' => $billing['fullName'] ?? null,
            'address' => $billing['address'] ?? null,
            'city' => $billing['city'] ?? null,
            'province' => $billing['province'] ?? null,
            'postalCode' => $billing['postalCode'] ?? null,
            'country' => $billing['country'] ?? null,
        ], fn (mixed $value): bool => filled($value));
    }
}
