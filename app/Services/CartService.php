<?php

namespace App\Services;

use App\Exceptions\ApiConflictException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\Requester;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Server-side carts. Only product/option/quantity are stored; every response
 * is priced live through OrderPricingService, exactly like /cart/quote.
 */
class CartService
{
    public function __construct(
        private readonly OrderPricingService $pricing,
        private readonly ProductCatalogService $catalog,
        private readonly ShippingResolver $shipping,
    ) {}

    /**
     * The requester's cart, or null when none exists and $create is false.
     */
    public function find(Requester $requester, bool $create = false): ?Cart
    {
        $owner = $requester->customer !== null
            ? ['customer_id' => $requester->customer->id]
            : ['token' => $requester->guestToken];

        $cart = $create
            ? Cart::query()->firstOrCreate($owner)
            : Cart::query()->where($owner)->first();

        // Only used by carts:prune (30 days), so an hourly touch is enough
        // and saves a write on almost every cart read.
        if ($cart !== null && ($cart->last_activity_at === null || $cart->last_activity_at->lt(now()->subHour()))) {
            $cart->forceFill(['last_activity_at' => now()])->save();
        }

        return $cart;
    }

    /**
     * The cart response body (without the envelope). A missing cart is empty.
     *
     * @return array<string, mixed>
     */
    public function present(?Cart $cart): array
    {
        $items = $cart === null ? collect() : $cart->items()->with('product:id,public_id')->orderBy('id')->get();

        $quote = $this->pricing->quote([
            'items' => $this->lines($items),
            'couponCode' => $cart?->coupon_code,
            'deliveryMethod' => $cart?->delivery_method,
            'country' => $cart?->country,
        ]);

        return [
            'items' => $quote['items'],
            'itemCount' => (int) array_sum(array_column($quote['items'], 'quantity')),
            'totals' => $quote['totals'],
            'totalsNpr' => $quote['totalsNpr'],
            'coupon' => $quote['coupon'],
            'couponError' => $quote['couponError'],
            'deliveryMethod' => $cart?->delivery_method ?? OrderPricingService::DEFAULT_DELIVERY_METHOD,
            'issues' => $quote['issues'],
        ];
    }

    /**
     * Checkout lines for PlaceOrderService (lineId recomputed there).
     *
     * @return array<int, array<string, mixed>>
     */
    public function checkoutItems(Cart $cart): array
    {
        return array_map(
            fn (array $line): array => array_intersect_key($line, array_flip(['productId', 'color', 'size', 'quantity'])),
            $this->lines($cart->items()->with('product:id,public_id')->orderBy('id')->get()),
        );
    }

    public function add(Cart $cart, string $productId, string $color, string $size, int $quantity): void
    {
        $product = $this->activeProduct($productId);
        $color = trim($color);
        $size = trim($size);

        $errors = [];

        foreach ($this->pricing->optionIssues($product, $color, $size) as $issue) {
            $errors[$issue['code'] === 'invalid_color' ? 'color' : 'size'] = $issue['message'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($cart, $product, $color, $size, $quantity): void {
            $item = $cart->items()
                ->where(['product_id' => $product->id, 'color' => $color, 'size' => $size])
                ->lockForUpdate()
                ->first();

            $total = min(Cart::MAX_LINE_QUANTITY, ($item?->quantity ?? 0) + $quantity);
            $this->assertStock($product, $color, $size, $total);

            $item === null
                ? $cart->items()->create(['product_id' => $product->id, 'color' => $color, 'size' => $size, 'quantity' => $total])
                : $item->update(['quantity' => $total]);
        });
    }

    public function update(Cart $cart, string $lineId, int $quantity): void
    {
        $item = $this->item($cart, $lineId);

        if ($quantity === 0) {
            $item->delete();

            return;
        }

        $quantity = min(Cart::MAX_LINE_QUANTITY, $quantity);

        if ($quantity > $item->quantity) {
            $product = $this->catalog->baseQuery()->whereKey($item->product_id)->first();

            if ($product !== null) {
                $this->assertStock($product, $item->color, $item->size, $quantity);
            }
        }

        $item->update(['quantity' => $quantity]);
    }

    public function remove(Cart $cart, string $lineId): void
    {
        $this->item($cart, $lineId)->delete();
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
        $cart->forceFill(['coupon_code' => null])->save();
    }

    public function applyCoupon(Cart $cart, string $code): void
    {
        $quote = $this->pricing->quote([
            'items' => $this->lines($cart->items()->with('product:id,public_id')->get()),
            'couponCode' => $code,
            'deliveryMethod' => $cart->delivery_method,
            'country' => $cart->country,
        ]);

        if ($quote['coupon'] === null) {
            throw ValidationException::withMessages(['code' => $quote['couponError'] ?? 'Invalid or expired coupon code.']);
        }

        $cart->forceFill(['coupon_code' => $quote['coupon']['code']])->save();
    }

    public function removeCoupon(Cart $cart): void
    {
        $cart->forceFill(['coupon_code' => null])->save();
    }

    public function setShipping(Cart $cart, string $method, ?string $country): void
    {
        if (! $this->shipping->methods($country)->contains('code', $method)) {
            throw ValidationException::withMessages([
                'deliveryMethod' => 'The selected delivery method is not available for this country.',
            ]);
        }

        $cart->forceFill(['delivery_method' => $method, 'country' => $country])->save();
    }

    /**
     * Move the guest cart into the customer's cart. Idempotent: without a
     * guest cart nothing happens.
     */
    public function merge(Cart $customerCart, string $guestToken): void
    {
        DB::transaction(function () use ($customerCart, $guestToken): void {
            $guest = Cart::query()->where('token', $guestToken)->whereNull('customer_id')->lockForUpdate()->first();

            if ($guest === null) {
                return;
            }

            $this->addMany($customerCart, $guest->items()->get(['product_id', 'color', 'size', 'quantity'])
                ->map(fn ($line): array => [$line->product_id, $line->color, $line->size, $line->quantity])
                ->all());

            if ($customerCart->coupon_code === null && $guest->coupon_code !== null) {
                $customerCart->forceFill(['coupon_code' => $guest->coupon_code])->save();
            }

            $guest->delete();
        });
    }

    /**
     * One-time import of a localStorage cart. Unknown or inactive products
     * are skipped; stock and option problems surface as quote issues.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function import(Cart $cart, array $items): void
    {
        $products = Product::query()->where('is_active', true)
            ->whereIn('public_id', array_column($items, 'productId'))
            ->pluck('id', 'public_id');

        $lines = [];

        foreach ($items as $line) {
            $productId = $products->get((string) $line['productId']);

            if ($productId !== null) {
                $lines[] = [$productId, trim((string) ($line['color'] ?? '')), trim((string) ($line['size'] ?? '')), (int) $line['quantity']];
            }
        }

        DB::transaction(fn () => $this->addMany($cart, $lines));
    }

    /**
     * Add many lines in two queries (locked read + one upsert), summing with
     * existing lines and capping each at Cart::MAX_LINE_QUANTITY.
     *
     * @param  array<int, array{0: int, 1: string, 2: string, 3: int}>  $lines  [product id, color, size, quantity]
     */
    private function addMany(Cart $cart, array $lines): void
    {
        if ($lines === []) {
            return;
        }

        $key = fn (int $productId, string $color, string $size): string => $productId."\0".$color."\0".$size;

        $existing = $cart->items()->lockForUpdate()->get(['product_id', 'color', 'size', 'quantity'])
            ->keyBy(fn ($item): string => $key((int) $item->product_id, (string) $item->color, (string) $item->size));

        $rows = [];
        $now = now();

        foreach ($lines as [$productId, $color, $size, $quantity]) {
            $k = $key($productId, $color, $size);
            $current = $rows[$k]['quantity'] ?? (int) ($existing->get($k)?->quantity ?? 0);

            $rows[$k] = [
                'cart_id' => $cart->id,
                'product_id' => $productId,
                'color' => $color,
                'size' => $size,
                'quantity' => min(Cart::MAX_LINE_QUANTITY, $current + $quantity),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        CartItem::query()->upsert(array_values($rows), ['cart_id', 'product_id', 'color', 'size'], ['quantity', 'updated_at']);
    }

    /**
     * Only the options and stock are needed to validate an add.
     */
    private function activeProduct(string $productId): Product
    {
        return Product::query()->where('is_active', true)->where('public_id', $productId)
            ->with(['colors:id,product_id,name', 'sizes:id,product_id,label'])
            ->first()
            ?? throw new HttpResponseException(ApiResponse::error('Product not found.', 404));
    }

    private function item(Cart $cart, string $lineId): CartItem
    {
        $lineId = mb_strtolower($lineId);

        return $cart->items()->with('product:id,public_id')->get()
            ->first(fn (CartItem $item): bool => $item->lineId() === $lineId)
            ?? throw new HttpResponseException(ApiResponse::error('Cart item not found.', 404));
    }

    private function assertStock(Product $product, string $color, string $size, int $quantity): void
    {
        $issue = $this->pricing->stockIssue($product, $quantity);

        if ($issue === null) {
            return;
        }

        throw new ApiConflictException(
            [[
                'lineId' => OrderPricingService::lineId((string) $product->public_id, $color, $size),
                'productId' => (string) $product->public_id,
                'code' => $issue['code'],
                'message' => $issue['message'],
                'available' => $issue['available'],
            ]],
            $issue['code'],
            $issue['message'],
        );
    }

    /**
     * @param  iterable<CartItem>  $items
     * @return array<int, array<string, mixed>>
     */
    private function lines(iterable $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $lines[] = [
                'lineId' => $item->lineId(),
                'productId' => (string) $item->product->public_id,
                'color' => $item->color,
                'size' => $item->size,
                'quantity' => $item->quantity,
                'addedAt' => $item->created_at?->getTimestampMs() ?? 0,
            ];
        }

        return $lines;
    }
}
