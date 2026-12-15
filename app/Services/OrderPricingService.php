<?php

namespace App\Services;

use App\Enums\Currency;
use App\Http\Resources\Api\ProductResource;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductSize;
use App\Support\ClientCurrency;
use Illuminate\Support\Collection;

/**
 * Prices a cart entirely server-side. The same service is used by the
 * stateless quote endpoint and by checkout, so the numbers on the cart page
 * and the persisted order can never disagree.
 *
 * All decisions (coupon eligibility) are made in USD; the NPR
 * figures are derived from the line-level NPR amounts.
 */
class OrderPricingService
{
    public function __construct(
        private readonly ProductCatalogService $catalog,
    ) {}

    /**
     * Build the stable cart line identifier used by receipts.
     */
    public static function lineId(string $productId, string $color, string $size): string
    {
        return mb_strtolower(sprintf(
            '%s_%s_%s',
            $productId,
            $color !== '' ? $color : 'default',
            $size !== '' ? $size : 'standard',
        ));
    }

    /**
     * Prices the lines in both currencies (orders store both). The coupon minimum
     * and coupon wording follow `$currency` (default: the visitor's). Responses
     * must go through present(), which keeps only that currency.
     *
     * @param  array{items: array<int, array<string, mixed>>, couponCode?: string|null}  $input
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     totals: array<string, mixed>,
     *     totalsNpr: array<string, int>,
     *     coupon: array<string, mixed>|null,
     *     couponError: string|null,
     *     issues: array<int, array<string, mixed>>
     * }
     */
    public function quote(array $input, ?Currency $currency = null): array
    {
        $currency ??= ClientCurrency::current();
        $lines = array_values($input['items'] ?? []);
        $products = $this->products($lines);

        $issues = [];
        $items = [];
        $subtotal = 0.0;
        $subtotalNpr = 0;

        foreach ($lines as $line) {
            $product = $products->get((string) ($line['productId'] ?? ''));

            if ($product === null) {
                $issues[] = $this->issue(
                    $line,
                    'unavailable',
                    'This product is no longer available.',
                    null,
                );

                continue;
            }

            $quantity = max(1, (int) ($line['quantity'] ?? 1));
            $color = trim((string) ($line['color'] ?? ''));
            $size = trim((string) ($line['size'] ?? ''));
            $issueCount = count($issues);

            foreach ($this->optionIssues($product, $color, $size) as $issue) {
                $issues[] = $this->issue($line, $issue['code'], $issue['message'], null);
            }

            // A product with sizes is priced and stocked per size.
            $variant = $product->variant($size) ?? $product;
            $stockIssue = $this->stockIssue($variant, $quantity);

            if ($stockIssue !== null) {
                $issues[] = $this->issue($line, $stockIssue['code'], $stockIssue['message'], $stockIssue['available']);
            }

            $price = round((float) $variant->price, 2);
            $priceNpr = (int) $variant->price_npr;
            $lineTotal = round($price * $quantity, 2);

            $items[] = [
                'lineId' => (string) ($line['lineId'] ?? ''),
                'productId' => (string) ($line['productId'] ?? ''),
                'color' => $color,
                'size' => $size,
                'quantity' => $quantity,
                'addedAt' => $line['addedAt'] ?? 0,
                'product' => ProductResource::present($product),
                'price' => $price,
                'priceNpr' => $priceNpr,
                'lineTotal' => $lineTotal,
                'lineTotalNpr' => $priceNpr * $quantity,
            ];

            // Lines with issues are listed but left out of the totals (KH-24); checkout rejects them with 409.
            if (count($issues) === $issueCount) {
                $subtotal += $lineTotal;
                $subtotalNpr += $priceNpr * $quantity;
            }
        }

        $subtotal = round($subtotal, 2);

        $couponResult = $this->resolveCoupon($input['couponCode'] ?? null, $subtotal, $subtotalNpr, $currency);
        $discount = $couponResult['discount'];

        // Shipping was removed (decision KH-03); the zero fields keep the response shape.
        $total = max(0.0, round($subtotal - $discount, 2));
        $discountNpr = $this->nprDiscount($couponResult['model'], $subtotalNpr);
        $totalNpr = max(0, $subtotalNpr - $discountNpr);

        return [
            'items' => $items,
            'totals' => [
                'subtotal' => $subtotal,
                'shipping' => 0.0,
                'estimatedTax' => 0,
                'discount' => $discount,
                'total' => $total,
                'shippingMethod' => null,
            ],
            'totalsNpr' => [
                'subtotal' => $subtotalNpr,
                'shipping' => 0,
                'estimatedTax' => 0,
                'discount' => $discountNpr,
                'total' => $totalNpr,
            ],
            'coupon' => $couponResult['coupon'],
            'couponError' => $couponResult['error'],
            'issues' => $issues,
        ];
    }

    /**
     * The response shape: amounts in `$currency` only (the other region's
     * prices are never sent), plus `currency`.
     *
     * @param  array<string, mixed>  $quote
     * @return array<string, mixed>
     */
    public function present(array $quote, ?Currency $currency = null): array
    {
        $currency ??= ClientCurrency::current();
        $npr = $currency === Currency::Npr;

        $items = array_map(function (array $item) use ($npr): array {
            $item['price'] = $npr ? $item['priceNpr'] : $item['price'];
            $item['lineTotal'] = $npr ? $item['lineTotalNpr'] : $item['lineTotal'];
            unset($item['priceNpr'], $item['lineTotalNpr']);

            return $item;
        }, $quote['items']);

        $totals = $npr ? [...$quote['totalsNpr'], 'shippingMethod' => null] : $quote['totals'];
        unset($quote['totalsNpr']);

        return [...$quote, 'items' => $items, 'totals' => $totals, 'currency' => $currency->value];
    }

    /**
     * The line problems the checkout must re-check under a lock.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    public function validateLines(array $lines, Collection $products): array
    {
        $issues = [];

        // Lines that differ only by colour share their size's (or product's) stock.
        $requested = [];
        $stockKey = fn (array $line): string => ($line['productId'] ?? '')."\0".mb_strtolower(trim((string) ($line['size'] ?? '')));

        foreach ($lines as $line) {
            $requested[$stockKey($line)] = ($requested[$stockKey($line)] ?? 0) + max(1, (int) ($line['quantity'] ?? 1));
        }

        foreach ($lines as $line) {
            $product = $products->get((string) ($line['productId'] ?? ''));

            if ($product === null) {
                $issues[] = $this->issue($line, 'unavailable', 'This product is no longer available.', null);

                continue;
            }

            $size = trim((string) ($line['size'] ?? ''));

            foreach ($this->optionIssues($product, trim((string) ($line['color'] ?? '')), $size) as $issue) {
                $issues[] = $this->issue($line, $issue['code'], $issue['message'], null);
            }

            $stockIssue = $this->stockIssue($product->variant($size) ?? $product, $requested[$stockKey($line)]);

            if ($stockIssue !== null) {
                $issues[] = $this->issue($line, $stockIssue['code'], $stockIssue['message'], $stockIssue['available']);
            }
        }

        return $issues;
    }

    /**
     * Map a per-line issue code to the 409 conflict code.
     */
    public static function conflictCode(string $issueCode): string
    {
        return match ($issueCode) {
            'invalid_color', 'invalid_size' => 'invalid_option',
            'unavailable' => 'unavailable',
            default => 'insufficient_stock',
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return Collection<string, Product>
     */
    private function products(array $lines): Collection
    {
        $ids = collect($lines)
            ->pluck('productId')
            ->filter(fn (mixed $id): bool => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return collect();
        }

        return $this->catalog->baseQuery()
            ->whereIn('public_id', $ids)
            ->get()
            ->keyBy('public_id');
    }

    /**
     * @return array<int, array{code: string, message: string}>
     */
    public function optionIssues(Product $product, string $color, string $size): array
    {
        $issues = [];

        if ($product->colors->isNotEmpty()) {
            $known = $product->colors->contains(
                fn ($option): bool => mb_strtolower((string) $option->name) === mb_strtolower($color),
            );

            if ($color === '' || ! $known) {
                $issues[] = ['code' => 'invalid_color', 'message' => 'The selected colour is no longer available.'];
            }
        }

        if ($product->sizes->isNotEmpty()) {
            $known = $product->sizes->contains(
                fn ($option): bool => mb_strtolower((string) $option->label) === mb_strtolower($size),
            );

            if ($size === '' || ! $known) {
                $issues[] = ['code' => 'invalid_size', 'message' => 'The selected size is no longer available.'];
            }
        }

        return $issues;
    }

    /**
     * @return array{code: string, message: string, available: int}|null
     */
    public function stockIssue(Product|ProductSize $item, int $quantity): ?array
    {
        $available = (int) $item->stock_quantity;

        if ($available <= 0) {
            return [
                'code' => 'out_of_stock',
                'message' => 'This product is currently out of stock.',
                'available' => 0,
            ];
        }

        if ($quantity > $available) {
            return [
                'code' => 'insufficient_stock',
                'message' => sprintf('Only %d left in stock.', $available),
                'available' => $available,
            ];
        }

        return null;
    }

    /**
     * @return array{coupon: array<string, mixed>|null, error: string|null, discount: float, model: Coupon|null}
     */
    private function resolveCoupon(mixed $code, float $subtotal, int $subtotalNpr, Currency $currency): array
    {
        $code = is_string($code) ? trim($code) : '';

        if ($code === '') {
            return ['coupon' => null, 'error' => null, 'discount' => 0.0, 'model' => null];
        }

        $coupon = Coupon::query()
            ->where('code', mb_strtoupper($code)) // stored upper-case; keeps coupons_code_unique usable
            ->first();

        if ($coupon === null || ! $coupon->isCurrentlyValid()) {
            return ['coupon' => null, 'error' => 'Invalid or expired coupon code.', 'discount' => 0.0, 'model' => null];
        }

        $npr = $currency === Currency::Npr;
        $meetsMinimum = $npr
            ? $coupon->min_subtotal_npr === null || $subtotalNpr >= (float) $coupon->min_subtotal_npr
            : $coupon->meetsMinimum($subtotal);

        if (! $meetsMinimum) {
            return [
                'coupon' => null,
                'error' => 'This coupon requires a minimum order of '.($npr
                    ? 'NPR '.number_format((float) $coupon->min_subtotal_npr)
                    : '$'.number_format((float) $coupon->min_subtotal, 2)).'.',
                'discount' => 0.0,
                'model' => null,
            ];
        }

        return [
            'coupon' => [
                'code' => $coupon->code,
                'type' => $coupon->type->value,
                // Fixed coupons show the amount in the visitor's currency only.
                'value' => $coupon->isFixed() && $npr ? (int) $coupon->value_npr : (float) $coupon->value,
                'label' => $this->couponLabel($coupon, $npr),
            ],
            'error' => null,
            'discount' => (float) $coupon->discountFor($subtotal),
            'model' => $coupon,
        ];
    }

    private function nprDiscount(?Coupon $coupon, int $subtotalNpr): int
    {
        if ($coupon === null) {
            return 0;
        }

        if ($coupon->isFixed()) {
            $discount = (int) $coupon->value_npr;
        } else {
            $discount = (int) round($subtotalNpr * (float) $coupon->value / 100);
        }

        return max(0, min($discount, $subtotalNpr));
    }

    private function couponLabel(Coupon $coupon, bool $npr): string
    {
        if ($coupon->isFixed()) {
            return $npr
                ? sprintf('%s (NPR %s Off)', $coupon->code, number_format((float) $coupon->value_npr))
                : sprintf('%s ($%s Off)', $coupon->code, number_format((float) $coupon->value, 2));
        }

        $percent = rtrim(rtrim(number_format((float) $coupon->value, 2, '.', ''), '0'), '.');

        return sprintf('%s (%s%% Off)', $coupon->code, $percent);
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function issue(array $line, string $code, string $message, ?int $available): array
    {
        return [
            'lineId' => (string) ($line['lineId'] ?? ''),
            'productId' => (string) ($line['productId'] ?? ''),
            'code' => $code,
            'message' => $message,
            'available' => $available,
        ];
    }
}
