<?php

namespace App\Http\Resources\Api;

use App\Models\Product;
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

        $images = $product->images
            ->map(fn ($image): string => $this->url($image->path))
            ->all();

        $payload = [
            'id' => $product->public_id,
            'etsyListingId' => $product->etsy_listing_id,
            'etsyUrl' => $product->etsy_url,
            'slug' => $product->slug,
            'name' => $product->name,
            'category' => $product->category?->name ?? '',
            'categorySlug' => $product->category?->slug ?? '',
            'price' => (float) $product->price,
            'originalPrice' => $product->compare_at_price === null ? null : (float) $product->compare_at_price,
            'priceNpr' => (int) $product->effective_price_npr,
            'originalPriceNpr' => $product->effective_compare_at_price_npr,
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
            'sizes' => $product->sizes->pluck('label')->values()->all(),
            'stockStatus' => $product->stock_status->value,
            'stockCount' => (int) $product->stock_quantity,
            'isBestseller' => (bool) $product->is_bestseller,
            'isNewArrival' => (bool) $product->is_new_arrival,
            'collectionSlugs' => $product->collections->pluck('slug')->values()->all(),
        ];

        return $this->withoutNulls($payload, [
            'etsyListingId',
            'etsyUrl',
            'originalPrice',
            'originalPriceNpr',
        ]);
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

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, string>  $optional
     * @return array<string, mixed>
     */
    private function withoutNulls(array $payload, array $optional): array
    {
        foreach ($optional as $key) {
            if ($payload[$key] === null) {
                unset($payload[$key]);
            }
        }

        return $payload;
    }

    private function url(?string $path): string
    {
        return $path === null || $path === '' ? '' : Storage::disk('public')->url($path);
    }
}
