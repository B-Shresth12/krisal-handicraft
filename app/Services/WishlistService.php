<?php

namespace App\Services;

use App\Http\Resources\Api\ProductResource;
use App\Models\Product;
use App\Models\WishlistItem;
use App\Support\ApiResponse;
use App\Support\Requester;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/**
 * Wishlists for guests (X-Guest-Token) and customers. Only active products
 * are returned, in the order they were added.
 */
class WishlistService
{
    public function __construct(private readonly ProductCatalogService $catalog) {}

    /**
     * @return array{ids: array<int, string>, products: array<int, array<string, mixed>>, count: int}
     */
    public function present(Requester $requester): array
    {
        $productIds = $this->owned($requester)->orderBy('id')->pluck('product_id');

        $products = $this->catalog->baseQuery()->whereIn('id', $productIds)->get()->keyBy('id');

        $ordered = $productIds->map(fn (int $id): ?Product => $products->get($id))->filter()->values();

        return [
            'ids' => $ordered->map(fn (Product $product): string => (string) $product->public_id)->all(),
            'products' => $ordered->map(fn (Product $product): array => ProductResource::present($product))->all(),
            'count' => $ordered->count(),
        ];
    }

    public function add(Requester $requester, string $productId): void
    {
        $id = Product::query()->where('is_active', true)->where('public_id', $productId)->value('id')
            ?? throw new HttpResponseException(ApiResponse::error('Product not found.', 404));

        $this->insert($requester, [$id]);
    }

    public function remove(Requester $requester, string $productId): void
    {
        $this->owned($requester)
            ->whereIn('product_id', Product::withTrashed()->where('public_id', $productId)->select('id'))
            ->delete();
    }

    public function clear(Requester $requester): void
    {
        $this->owned($requester)->delete();
    }

    /**
     * Union the guest wishlist into the customer's and drop the guest rows.
     */
    public function merge(Requester $customer, string $guestToken): void
    {
        DB::transaction(function () use ($customer, $guestToken): void {
            $guestIds = WishlistItem::query()->where('guest_token', $guestToken)->whereNull('customer_id')
                ->orderBy('id')->pluck('product_id')->all();

            $this->insert($customer, $guestIds);
            WishlistItem::query()->where('guest_token', $guestToken)->whereNull('customer_id')->delete();
        });
    }

    /**
     * One-time import of localStorage ids; unknown or inactive ids are skipped.
     *
     * @param  array<int, string>  $ids
     */
    public function sync(Requester $requester, array $ids): void
    {
        $products = Product::query()->where('is_active', true)->whereIn('public_id', $ids)->pluck('id', 'public_id');

        $this->insert($requester, collect($ids)->map(fn (string $id): ?int => $products->get($id))->filter()->unique()->values()->all());
    }

    /**
     * Idempotent insert keeping the given order; the unique indexes make
     * concurrent duplicate adds harmless.
     *
     * @param  array<int, int>  $productIds
     */
    private function insert(Requester $requester, array $productIds): void
    {
        $now = now();

        // One multi-row INSERT; rows get ids in list order, which keeps the order.
        WishlistItem::query()->insertOrIgnore(array_map(fn (int $productId): array => [
            'customer_id' => $requester->customer?->id,
            'guest_token' => $requester->customer === null ? $requester->guestToken : null,
            'product_id' => $productId,
            'created_at' => $now,
        ], array_values(array_unique($productIds))));
    }

    /**
     * @return Builder<WishlistItem>
     */
    private function owned(Requester $requester): Builder
    {
        return $requester->customer !== null
            ? WishlistItem::query()->where('customer_id', $requester->customer->id)
            : WishlistItem::query()->where('guest_token', $requester->guestToken)->whereNull('customer_id');
    }
}
