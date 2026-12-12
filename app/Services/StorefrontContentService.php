<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Page;
use App\Models\ProductImage;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Read queries for the non-product storefront content: categories,
 * collections, testimonials and content pages. All queries eager load what the API
 * resources render so lazy loading is never triggered.
 */
class StorefrontContentService
{
    /**
     * @return SupportCollection<int, Category>
     */
    public function categories(bool $featuredOnly = false): SupportCollection
    {
        return Category::query()
            ->where('is_active', true)
            ->when($featuredOnly, fn (Builder $query) => $query
                ->where('is_featured', true)
                // The nav must not lead to an empty category.
                ->whereHas('products', fn (Builder $products) => $products->where('is_active', true))
                ->limit(Category::MAX_FEATURED))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function category(string $slug): ?Category
    {
        return Category::query()
            ->where('is_active', true)
            ->where('slug', $slug)
            ->first();
    }

    /**
     * @return SupportCollection<int, Collection>
     */
    public function collections(bool $featuredOnly = false): SupportCollection
    {
        return $this->collectionQuery()
            ->when($featuredOnly, fn (Builder $query) => $query->where('is_featured', true))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function collection(string $slug): ?Collection
    {
        return $this->collectionQuery()
            ->where('slug', $slug)
            ->first();
    }

    /**
     * @return SupportCollection<int, Review>
     */
    public function reviews(bool $featuredOnly, int $limit): SupportCollection
    {
        return Review::query()
            ->approved()
            ->when($featuredOnly, fn (Builder $query) => $query->featured())
            ->with('product:id,name')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function page(string $slug): ?Page
    {
        return Page::query()->where('slug', $slug)->first();
    }

    private function collectionQuery(): Builder
    {
        return Collection::query()
            ->where('is_active', true)
            ->select('collections.*')
            ->withCount([
                'products as item_count' => fn (Builder $query) => $query->where('products.is_active', true),
            ])
            ->addSelect(['fallback_image' => $this->fallbackImageQuery()]);
    }

    /**
     * The image of the collection's first active product, used when the
     * collection has no image of its own.
     */
    private function fallbackImageQuery(): Builder
    {
        return ProductImage::query()
            ->select('product_images.path')
            ->join('collection_product', 'collection_product.product_id', '=', 'product_images.product_id')
            ->join('products', 'products.id', '=', 'product_images.product_id')
            ->whereColumn('collection_product.collection_id', 'collections.id')
            ->where('products.is_active', true)
            ->whereNull('products.deleted_at')
            ->orderBy('product_images.sort_order')
            ->orderBy('product_images.id')
            ->limit(1);
    }
}
