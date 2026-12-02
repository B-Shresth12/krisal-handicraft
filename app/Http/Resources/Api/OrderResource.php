<?php

namespace App\Http\Resources\Api;

use App\Enums\PaymentProvider;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\OrderPricingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The order receipt returned by checkout and order lookup. Items are rebuilt
 * from the order snapshots so a later price or product edit cannot rewrite a
 * past receipt.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;

        return [
            'orderReference' => $order->reference,
            'createdAt' => $order->placed_at?->toIso8601String() ?? '',
            'items' => $order->items
                ->map(fn (OrderItem $item): array => $this->item($item))
                ->all(),
            'totals' => [
                'subtotal' => (float) $order->subtotal_usd,
                'shipping' => (float) $order->shipping_usd,
                'estimatedTax' => (float) $order->tax_usd,
                'discount' => (float) $order->discount_usd,
                'total' => (float) $order->total_usd,
                'shippingMethod' => $this->shippingMethod(),
            ],
            'totalsNpr' => [
                'subtotal' => (int) round((float) $order->subtotal_npr),
                'shipping' => (int) round((float) $order->shipping_npr),
                'estimatedTax' => (int) round((float) $order->tax_npr),
                'discount' => (int) round((float) $order->discount_npr),
                'total' => (int) round((float) $order->total_npr),
            ],
            'currency' => $order->display_currency->value,
            'exchangeRate' => (float) $order->exchange_rate,
            'shippingAddress' => $this->address($order->shipping_address ?? [], true),
            'billingAddress' => $this->address($order->billing_address ?? [], false),
            'deliveryMethod' => $this->deliveryMethod($order),
            'paymentMethod' => self::paymentMethod($order),
            'paymentStatus' => $order->payment_status->value,
            'status' => $order->status->statusLabel(),
            'statusCode' => $order->status->value,
            'isSimulated' => false,
            'message' => 'Your order has been received. We will contact you to confirm payment and dispatch details.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(OrderItem $item): array
    {
        $productId = (string) $item->product_public_id;
        $color = (string) ($item->color_name ?? '');
        $size = (string) ($item->size_label ?? '');
        $product = $item->product;

        return [
            'lineId' => OrderPricingService::lineId($productId, $color, $size),
            'productId' => $productId,
            'color' => $color,
            'size' => $size,
            'quantity' => (int) $item->quantity,
            'addedAt' => 0,
            'product' => $product !== null
                ? ProductResource::present($product)
                : $this->snapshotProduct($item),
            'price' => (float) $item->unit_price_usd,
            'priceNpr' => (int) round((float) $item->unit_price_npr),
            'lineTotal' => (float) $item->line_total_usd,
            'lineTotalNpr' => (int) round((float) $item->line_total_npr),
        ];
    }

    /**
     * A product-shaped object for an order whose product no longer exists.
     *
     * @return array<string, mixed>
     */
    private function snapshotProduct(OrderItem $item): array
    {
        return [
            'id' => (string) $item->product_public_id,
            'slug' => '',
            'name' => (string) $item->product_name,
            'category' => '',
            'categorySlug' => '',
            'price' => (float) $item->unit_price_usd,
            'priceNpr' => (int) round((float) $item->unit_price_npr),
            'rating' => 0.0,
            'reviewCount' => 0,
            'image' => '',
            'images' => [],
            'shortDescription' => '',
            'description' => '',
            'specifications' => (object) [],
            'colors' => [],
            'sizes' => [],
            'stockStatus' => 'out_of_stock',
            'stockCount' => 0,
            'isBestseller' => false,
            'isNewArrival' => false,
            'collectionSlugs' => [],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function shippingMethod(): ?array
    {
        /** @var Order $order */
        $order = $this->resource;
        $snapshot = $order->shipping_method_snapshot;

        if (is_array($snapshot) && $snapshot !== []) {
            $method = [
                'id' => (string) ($snapshot['id'] ?? ''),
                'name' => (string) ($snapshot['name'] ?? ''),
                'deliveryTime' => (string) ($snapshot['deliveryTime'] ?? ''),
                'price' => (float) ($snapshot['price'] ?? 0),
            ];

            if (array_key_exists('freeThreshold', $snapshot) && $snapshot['freeThreshold'] !== null) {
                $method['freeThreshold'] = (float) $snapshot['freeThreshold'];
            }

            return $method;
        }

        $relation = $order->shippingMethod;

        if ($relation === null) {
            return null;
        }

        $method = [
            'id' => $relation->code,
            'name' => $relation->name,
            'deliveryTime' => (string) $relation->delivery_time,
            'price' => (float) $relation->price,
        ];

        if ($relation->free_threshold !== null) {
            $method['freeThreshold'] = (float) $relation->free_threshold;
        }

        return $method;
    }

    private function deliveryMethod(Order $order): string
    {
        $snapshot = $order->shipping_method_snapshot;

        if (is_array($snapshot) && filled($snapshot['id'] ?? null)) {
            return (string) $snapshot['id'];
        }

        return (string) ($order->shippingMethod?->code ?? '');
    }

    /**
     * The storefront payment id for the order's provider (stripe => card).
     */
    public static function paymentMethod(Order $order): string
    {
        return match ($order->payment_provider) {
            PaymentProvider::Cod => 'cod',
            PaymentProvider::Fonepay => 'fonepay',
            PaymentProvider::Stripe => 'card',
            default => $order->payment_provider->value,
        };
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>
     */
    private function address(array $address, bool $shipping): array
    {
        $keys = $shipping
            ? ['fullName', 'email', 'phone', 'address', 'city', 'province', 'postalCode', 'country']
            : ['fullName', 'address', 'city', 'province', 'postalCode', 'country'];

        $payload = [];

        foreach ($keys as $key) {
            if (filled($address[$key] ?? null)) {
                $payload[$key] = $address[$key];
            }
        }

        if ($shipping && filled($address['orderNotes'] ?? null)) {
            $payload['orderNotes'] = $address['orderNotes'];
        }

        return $payload;
    }
}
