<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Read-only catalog queries for the public storefront API. Keeping the
 * filtering and ordering here keeps the controller thin and makes the rules
 * easy to unit test.
 */
class ProductCatalogService
{
    public const DEFAULT_LIMIT = 100;

    public const MAX_LIMIT = 100;

    /**
     * The relations the ProductResource needs. Loading them here means list
     * endpoints never trigger a lazy load (preventLazyLoading is enabled).
     */
    public function withApiRelations(Builder|Relation $query): Builder|Relation
    {
        return $query->with([
            'category',
            'images' => fn ($images) => $images->orderBy('sort_order')->orderBy('id'),
            'colors' => fn ($colors) => $colors->orderBy('sort_order')->orderBy('id'),
            'sizes' => fn ($sizes) => $sizes->orderBy('sort_order')->orderBy('id'),
            'specifications' => fn ($specs) => $specs->orderBy('sort_order')->orderBy('id'),
            'collections' => fn ($collections) => $collections
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id'),
        ]);
    }

    public function baseQuery(): Builder
    {
        return $this->withApiRelations(
            Product::query()->where('is_active', true),
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{products: Collection<int, Product>, total: int}
     */
    public function search(array $filters): array
    {
        $query = $this->baseQuery();
        $this->applyFilters($query, $filters);

        $total = (clone $query)->count();
        $limit = $this->limit($filters['limit'] ?? null);
        $ids = $this->parseIds($filters['ids'] ?? null);

        if ($ids !== []) {
            $positions = array_flip($ids);

            $products = $query->get()
                ->sortBy(fn (Product $product): int => $positions[$product->public_id] ?? PHP_INT_MAX)
                ->take($limit)
                ->values();
        } else {
            $this->applySort($query, $filters['sort'] ?? null);

            $products = $query->limit($limit)->get();
        }

        return ['products' => $products, 'total' => $total];
    }

    public function find(string $idOrSlug): ?Product
    {
        return $this->baseQuery()
            ->where(fn (Builder $query) => $query
                ->where('public_id', $idOrSlug)
                ->orWhere('slug', $idOrSlug))
            ->first();
    }

    /**
     * @return Collection<int, Product>
     */
    public function featured(int $limit): Collection
    {
        return $this->naturalOrder($this->baseQuery())->limit($limit)->get();
    }

    /**
     * @return Collection<int, Product>
     */
    public function bestsellers(int $limit): Collection
    {
        $products = $this->naturalOrder(
            $this->baseQuery()->where('is_bestseller', true),
        )->limit($limit)->get();

        return $products->isNotEmpty()
            ? $products
            : $this->featured($limit);
    }

    /**
     * @return Collection<int, Product>
     */
    public function newArrivals(int $limit): Collection
    {
        $products = $this->naturalOrder(
            $this->baseQuery()->where('is_new_arrival', true),
        )->limit($limit)->get();

        return $products->isNotEmpty()
            ? $products
            : $this->featured($limit);
    }

    /**
     * @return Collection<int, Product>
     */
    public function related(Product $product, int $limit): Collection
    {
        $related = $this->naturalOrder(
            $this->baseQuery()
                ->where('category_id', $product->category_id)
                ->whereKeyNot($product->getKey()),
        )->limit($limit)->get();

        if ($related->count() >= $limit) {
            return $related;
        }

        $fill = $this->naturalOrder(
            $this->baseQuery()
                ->whereKeyNot($product->getKey())
                ->whereNotIn('id', $related->pluck('id')),
        )->limit($limit - $related->count())->get();

        return $related->concat($fill)->values();
    }

    public function limit(mixed $value, int $default = self::DEFAULT_LIMIT): int
    {
        if (! is_numeric($value)) {
            return $default;
        }

        return max(1, min(self::MAX_LIMIT, (int) $value));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $category = $this->stringValue($filters['category'] ?? null);

        if ($category !== null && mb_strtolower($category) !== 'all') {
            $needle = mb_strtolower($category);

            $query->where(function (Builder $query) use ($needle): void {
                $query
                    ->whereHas('category', function (Builder $category) use ($needle): void {
                        $category
                            ->whereRaw('lower(slug) = ?', [$needle])
                            ->orWhereRaw('lower(name) like ?', ['%'.$needle.'%']);
                    })
                    ->orWhereHas('collections', function (Builder $collection) use ($needle): void {
                        $collection->whereRaw('lower(slug) = ?', [$needle]);
                    });
            });
        }

        $collection = $this->stringValue($filters['collection'] ?? null);

        if ($collection !== null) {
            $query->whereHas('collections', function (Builder $relation) use ($collection): void {
                $relation->whereRaw('lower(slug) = ?', [mb_strtolower($collection)]);
            });
        }

        $search = $this->stringValue($filters['search'] ?? null);

        if ($search !== null) {
            $needle = '%'.mb_strtolower($search).'%';

            $query->where(function (Builder $query) use ($needle): void {
                $query
                    ->whereRaw('lower(products.name) like ?', [$needle])
                    ->orWhereRaw('lower(products.description) like ?', [$needle])
                    ->orWhereRaw('lower(products.short_description) like ?', [$needle])
                    ->orWhereHas('category', function (Builder $category) use ($needle): void {
                        $category->whereRaw('lower(name) like ?', [$needle]);
                    });
            });
        }

        if (is_numeric($filters['minPrice'] ?? null)) {
            $query->where('price', '>=', (float) $filters['minPrice']);
        }

        if (is_numeric($filters['maxPrice'] ?? null)) {
            $query->where('price', '<=', (float) $filters['maxPrice']);
        }

        if (is_numeric($filters['minRating'] ?? null)) {
            $query->where('rating', '>=', (float) $filters['minRating']);
        }

        if ($this->isTruthy($filters['inStockOnly'] ?? null)) {
            // Matches the StockStatus accessor: in stock means above the
            // configured low-stock threshold, so low stock is excluded.
            $query->where('stock_quantity', '>', (int) config('shop.low_stock_threshold', 2));
        }

        $ids = $this->parseIds($filters['ids'] ?? null);

        if ($ids !== []) {
            $query->whereIn('public_id', $ids);
        }
    }

    private function applySort(Builder $query, mixed $sort): void
    {
        match ($this->stringValue($sort)) {
            'newest' => $query
                ->orderByDesc('is_new_arrival')
                ->orderBy('sort_order')
                ->orderBy('id'),
            'bestseller' => $query
                ->orderByDesc('is_bestseller')
                ->orderBy('sort_order')
                ->orderBy('id'),
            'price_asc' => $query
                ->orderBy('price')
                ->orderBy('sort_order')
                ->orderBy('id'),
            'price_desc' => $query
                ->orderByDesc('price')
                ->orderBy('sort_order')
                ->orderBy('id'),
            'rating' => $query
                ->orderByDesc('rating')
                ->orderBy('sort_order')
                ->orderBy('id'),
            default => $query
                ->orderBy('sort_order')
                ->orderBy('id'),
        };
    }

    private function naturalOrder(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return array<int, string>
     */
    private function parseIds(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return [];
        }

        $ids = [];

        foreach ($value as $id) {
            if (! is_scalar($id)) {
                continue;
            }

            $id = trim((string) $id);

            if ($id !== '' && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private function stringValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function isTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }
}
