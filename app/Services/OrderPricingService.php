<?php

namespace App\Services;

use App\Http\Resources\Api\ProductResource;
use App\Models\Coupon;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Prices a cart entirely server-side. The same service is used by the
 * stateless quote endpoint and by checkout, so the numbers on the cart page
 * and the persisted order can never disagree.
 *
 * All decisions (coupon eligibility, free shipping) are made in USD; the NPR
 * figures are derived from the line-level NPR amounts.
 */
class OrderPricingService
{
    public const DEFAULT_DELIVERY_METHOD = 'standard';

    public function __construct(
        private readonly ProductCatalogService $catalog,
        private readonly ShippingResolver $shipping,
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
     * @param  array{items: array<int, array<string, mixed>>, couponCode?: string|null, deliveryMethod?: string|null, country?: string|null}  $input
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     totals: array<string, mixed>,
     *     totalsNpr: array<string, int>,
     *     coupon: array<string, mixed>|null,
     *     couponError: string|null,
     *     issues: array<int, array<string, mixed>>
     * }
     */
    public function quote(array $input): array
    {
        $lines = array_values($input['items'] ?? []);
        $products = $this->products($lines);

        $issues = [];
        $items = [];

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

            foreach ($this->optionIssues($product, $color, $size) as $issue) {
                $issues[] = $this->issue($line, $issue['code'], $issue['message'], null);
            }

            $stockIssue = $this->stockIssue($product, $quantity);

            if ($stockIssue !== null) {
                $issues[] = $this->issue($line, $stockIssue['code'], $stockIssue['message'], $stockIssue['available']);
            }

            $price = round((float) $product->price, 2);
            $priceNpr = (int) $product->effective_price_npr;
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
        }

        $subtotal = round(array_sum(array_column($items, 'lineTotal')), 2);
        $subtotalNpr = (int) array_sum(array_column($items, 'lineTotalNpr'));

        $couponResult = $this->resolveCoupon($input['couponCode'] ?? null, $subtotal);
        $discount = $couponResult['discount'];

        $method = $this->shipping->method(
            $input['country'] ?? null,
            $this->deliveryCode($input['deliveryMethod'] ?? null),
        );

        $shipping = 0.0;
        $shippingNpr = 0;
        $shippingMethod = null;

        if ($method !== null) {
            $isFree = $method->free_threshold !== null
                && $subtotal >= (float) $method->free_threshold;

            $shipping = $isFree ? 0.0 : (float) $method->price;
            $shippingNpr = $isFree ? 0 : (int) $method->effective_price_npr;

            $shippingMethod = [
                'id' => $method->code,
                'name' => $method->name,
                'deliveryTime' => (string) $method->delivery_time,
                'price' => (float) $method->price,
            ];

            if ($method->free_threshold !== null) {
                $shippingMethod['freeThreshold'] = (float) $method->free_threshold;
            }
        }

        $total = max(0.0, round($subtotal + $shipping - $discount, 2));
        $discountNpr = $this->nprDiscount($couponResult['model'], $subtotalNpr);
        $totalNpr = max(0, $subtotalNpr + $shippingNpr - $discountNpr);

        return [
            'items' => $items,
            'totals' => [
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'estimatedTax' => 0,
                'discount' => $discount,
                'total' => $total,
                'shippingMethod' => $shippingMethod,
            ],
            'totalsNpr' => [
                'subtotal' => $subtotalNpr,
                'shipping' => $shippingNpr,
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
     * The line problems the checkout must re-check under a lock.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    public function validateLines(array $lines, Collection $products): array
    {
        $issues = [];

        // Several lines (colours/sizes) of one product share its stock.
        $requested = [];

        foreach ($lines as $line) {
            $id = (string) ($line['productId'] ?? '');
            $requested[$id] = ($requested[$id] ?? 0) + max(1, (int) ($line['quantity'] ?? 1));
        }

        foreach ($lines as $line) {
            $product = $products->get((string) ($line['productId'] ?? ''));

            if ($product === null) {
                $issues[] = $this->issue($line, 'unavailable', 'This product is no longer available.', null);

                continue;
            }

            $quantity = max(1, (int) ($line['quantity'] ?? 1));

            foreach ($this->optionIssues($product, trim((string) ($line['color'] ?? '')), trim((string) ($line['size'] ?? ''))) as $issue) {
                $issues[] = $this->issue($line, $issue['code'], $issue['message'], null);
            }

            $stockIssue = $this->stockIssue($product, max($quantity, $requested[(string) $line['productId']]));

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

    private function deliveryCode(mixed $deliveryMethod): string
    {
        $code = trim((string) $deliveryMethod);

        return $code !== '' ? $code : self::DEFAULT_DELIVERY_METHOD;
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
    public function stockIssue(Product $product, int $quantity): ?array
    {
        $available = (int) $product->stock_quantity;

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
    private function resolveCoupon(mixed $code, float $subtotal): array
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

        if (! $coupon->meetsMinimum($subtotal)) {
            return [
                'coupon' => null,
                'error' => sprintf(
                    'This coupon requires a minimum order of $%s.',
                    number_format((float) $coupon->min_subtotal, 2),
                ),
                'discount' => 0.0,
                'model' => null,
            ];
        }

        return [
            'coupon' => [
                'code' => $coupon->code,
                'type' => $coupon->type->value,
                'value' => (float) $coupon->value,
                'label' => $this->couponLabel($coupon),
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
            $discount = (int) ($coupon->effective_value_npr ?? 0);
        } else {
            $discount = (int) round($subtotalNpr * (float) $coupon->value / 100);
        }

        return max(0, min($discount, $subtotalNpr));
    }

    private function couponLabel(Coupon $coupon): string
    {
        if ($coupon->isFixed()) {
            return sprintf('%s ($%s Off)', $coupon->code, number_format((float) $coupon->value, 2));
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
