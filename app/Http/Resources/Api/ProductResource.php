<?php

namespace App\Http\Resources\Api;

use App\Enums\Currency;
use App\Models\Product;
use App\Support\ClientCurrency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * The single product shape used by every storefront endpoint.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * The storefront consumes the payload directly, without a "data" wrapper.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * Shape a product outside an HTTP response (services and order receipts).
     *
     * @return array<string, mixed>
     */
    public static function present(Product $product): array
    {
        return (new self($product))->toArray(Request::create('/'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Product $product */
        $product = $this->resource;
        $currency = ClientCurrency::current();

        $images = $product->images
            ->map(fn ($image): string => $this->url($image->path))
            ->all();

        $payload = [
            'id' => $product->public_id,
            'slug' => $product->slug,
            'name' => $product->name,
            'category' => $product->category?->name ?? '',
            'categorySlug' => $product->category?->slug ?? '',
            // Only the visitor's currency is ever sent (decided by IP, see ClientCurrency).
            'price' => $currency === Currency::Npr ? (int) $product->price_npr : (float) $product->price,
            'currency' => $currency->value,
            'rating' => (float) $product->rating,
            'reviewCount' => (int) $product->review_count,
            'image' => $images[0] ?? '',
            'images' => $images,
            'shortDescription' => (string) $product->short_description,
            'description' => (string) $product->description,
            'specifications' => $this->specifications(),
            'colors' => $product->colors
                ->map(fn ($color): array => ['name' => $color->name, 'hex' => (string) $color->hex])
                ->all(),
            // Each size is a variant with its own price (visitor's currency only) and stock.
            'sizes' => $product->sizes
                ->map(fn ($size): array => [
                    'label' => $size->label,
                    'price' => $currency === Currency::Npr ? (int) $size->price_npr : (float) $size->price,
                    'stockStatus' => $size->stock_status->value,
                    'stockCount' => (int) $size->stock_quantity,
                ])
                ->values()
                ->all(),
            'stockStatus' => $product->stock_status->value,
            'stockCount' => (int) $product->stock_quantity,
            'isBestseller' => (bool) $product->is_bestseller,
            'isNewArrival' => (bool) $product->is_new_arrival,
            'collectionSlugs' => $product->collections->pluck('slug')->values()->all(),
        ];

        return $payload;
    }

    /**
     * Specifications are a label => value map, always encoded as a JSON object
     * even when it is empty.
     */
    private function specifications(): object
    {
        $specifications = [];

        foreach ($this->resource->specifications as $specification) {
            $specifications[$specification->label] = (string) $specification->value;
        }

        return (object) $specifications;
    }

    private function url(?string $path): string
    {
        return $path === null || $path === '' ? '' : Storage::disk('public')->url($path);
    }
}
