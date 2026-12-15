<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Read-only catalog queries for the public storefront API. Every list is one
 * SQL query for the products plus a fixed set of six constrained eager loads
 * (see docs/performance.md), so the query count never grows with the rows.
 */
class ProductCatalogService
{
    public const DEFAULT_LIMIT = 100;

    public const MAX_LIMIT = 100;

    public const DEFAULT_PER_PAGE = 20;

    /**
     * The relations the ProductResource needs, selecting only the columns it
     * reads. Loading them here means list endpoints never trigger a lazy load.
     * Children are ordered (product_id, sort_order, id), which is the same
     * order within each product but matches the (product_id, sort_order)
     * indexes exactly, so MySQL needs no filesort for large lists.
     */
    public function withApiRelations(Builder|Relation $query): Builder|Relation
    {
        return $query->with([
            'category:id,slug,name',
            'images' => fn ($images) => $images->select(['id', 'product_id', 'path', 'sort_order'])->orderBy('product_id')->orderBy('sort_order')->orderBy('id'),
            'colors' => fn ($colors) => $colors->select(['id', 'product_id', 'name', 'hex', 'sort_order'])->orderBy('product_id')->orderBy('sort_order')->orderBy('id'),
            'sizes' => fn ($sizes) => $sizes->select(['id', 'product_id', 'label', 'price', 'price_npr', 'stock_quantity', 'sort_order'])->orderBy('product_id')->orderBy('sort_order')->orderBy('id'),
            'specifications' => fn ($specs) => $specs->select(['id', 'product_id', 'label', 'value', 'sort_order'])->orderBy('product_id')->orderBy('sort_order')->orderBy('id'),
            'collections' => fn ($collections) => $collections
                ->select(['collections.id', 'collections.slug'])
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('collections.id'),
        ]);
    }

    public function baseQuery(): Builder
    {
        return $this->withApiRelations($this->activeQuery());
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{products: Collection<int, Product>, total: int, meta: array<string, int>|null}
     */
    public function search(array $filters): array
    {
        $query = $this->activeQuery();
        $this->applyFilters($query, $filters);

        $total = (clone $query)->count();
        $ids = $this->parseIds($filters['ids'] ?? null);
        [$offset, $take, $meta] = $this->window($filters, $total);

        $this->withApiRelations($query);

        if ($ids !== []) {
            // At most the requested ids match, so ordering them in PHP is cheap.
            $positions = array_flip($ids);

            $products = $query->get()
                ->sortBy(fn (Product $product): int => $positions[$product->public_id] ?? PHP_INT_MAX)
                ->slice($offset, $take)
                ->values();
        } else {
            $this->applySort($query, $filters['sort'] ?? null, $this->priceColumn($filters));

            // For the natural order MySQL picks another (is_active, deleted_at, ...)
            // composite, or a full scan with USE INDEX, and filesorts; deep
            // pages ran 3-4x slower than with the matching index
            // (docs/performance.md). On SQLite this is INDEXED BY.
            if ($this->isNaturalOrder($filters)) {
                $query->forceIndex('products_active_sort_idx');
            }

            $products = $take > 0 ? $query->offset($offset)->limit($take)->get() : new \Illuminate\Database\Eloquent\Collection;
        }

        return ['products' => $products, 'total' => $total, 'meta' => $meta];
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
     * An active product's identity columns only (no relations), for endpoints
     * that need the product to exist but not to render it.
     */
    public function findLight(string $idOrSlug): ?Product
    {
        return $this->activeQuery()
            ->select(['id', 'public_id', 'category_id', 'name'])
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
     * Flagged products in natural order; all products when none is flagged.
     *
     * @return Collection<int, Product>
     */
    public function bestsellers(int $limit): Collection
    {
        return $this->flagged('is_bestseller', $limit);
    }

    /**
     * @return Collection<int, Product>
     */
    public function newArrivals(int $limit): Collection
    {
        return $this->flagged('is_new_arrival', $limit);
    }

    /**
     * Same category first, then any other product, never the product itself;
     * one UNION ALL query of two index-ordered, limited halves.
     *
     * @return Collection<int, Product>
     */
    public function related(Product $product, int $limit): Collection
    {
        $half = fn (Builder $query, int $rank): Builder => $query
            ->select('products.*')
            ->selectRaw("{$rank} as related_rank")
            ->whereKeyNot($product->getKey())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit($limit);

        $categoryId = $product->category_id;

        $same = $this->activeQuery()->when(
            $categoryId === null,
            fn (Builder $query) => $query->whereRaw('1 = 0'),
            fn (Builder $query) => $query->where('category_id', $categoryId),
        );

        $others = $this->activeQuery()->when(
            $categoryId !== null,
            fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('category_id', '!=', $categoryId)
                ->orWhereNull('category_id')),
        );

        return $this->withApiRelations(
            Product::query()->fromSub($half($same, 0)->unionAll($half($others, 1)->toBase()), 'products'),
        )
            ->orderBy('related_rank')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function limit(mixed $value, int $default = self::DEFAULT_LIMIT): int
    {
        if (! is_numeric($value)) {
            return $default;
        }

        return max(1, min(self::MAX_LIMIT, (int) $value));
    }

    private function activeQuery(): Builder
    {
        return Product::query()->where('products.is_active', true);
    }

    /**
     * Ordering by the flag first lets one indexed query answer both cases:
     * if the first row is flagged, every flagged row precedes the rest.
     *
     * @return Collection<int, Product>
     */
    private function flagged(string $flag, int $limit): Collection
    {
        $products = $this->baseQuery()
            ->orderByDesc($flag)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($products->isNotEmpty() && $products->first()->{$flag}) {
            return $products->filter(fn (Product $product): bool => (bool) $product->{$flag})->values();
        }

        return $products;
    }

    /**
     * Offset, row count and optional pagination meta. With page/perPage the
     * response is paginated; otherwise `limit` (1-100, default 100) applies,
     * further capped by shop.max_products_per_request.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: int, 1: int, 2: array<string, int>|null}
     */
    private function window(array $filters, int $total): array
    {
        $page = $filters['page'] ?? null;
        $perPage = $filters['perPage'] ?? null;

        if (is_numeric($page) || is_numeric($perPage)) {
            $perPage = is_numeric($perPage) ? max(1, min(self::MAX_LIMIT, (int) $perPage)) : self::DEFAULT_PER_PAGE;
            $page = is_numeric($page) ? max(1, (int) $page) : 1;

            return [($page - 1) * $perPage, $perPage, [
                'currentPage' => $page,
                'lastPage' => max(1, (int) ceil($total / $perPage)),
                'perPage' => $perPage,
                'total' => $total,
            ]];
        }

        // `limit` keeps its documented default (100); the config is an extra
        // upper bound for deployments that want smaller responses.
        $take = min($this->limit($filters['limit'] ?? null), max(1, (int) config('shop.max_products_per_request', 1000)));

        return [0, $take, null];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $category = $this->stringValue($filters['category'] ?? null);

        if ($category !== null && mb_strtolower($category) !== 'all') {
            // The product's own category only (KH-11); collection membership is ?collection=.
            // Slugs are stored lowercase, so equality keeps the slug index usable.
            $query->whereHas('category', fn (Builder $relation) => $relation->where('slug', mb_strtolower($category)));
        }

        $collection = $this->stringValue($filters['collection'] ?? null);

        if ($collection !== null) {
            $query->whereHas('collections', function (Builder $relation) use ($collection): void {
                $relation->where('slug', mb_strtolower($collection));
            });
        }

        $search = $this->stringValue($filters['search'] ?? null);

        if ($search !== null) {
            // `%` and `_` are literal (KH-17); '!' is the escape char so MySQL and SQLite agree and `\` stays literal.
            $needle = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            $query->where(function (Builder $query) use ($needle): void {
                $query
                    ->whereRaw("lower(products.name) like ? escape '!'", [$needle])
                    ->orWhereRaw("lower(products.description) like ? escape '!'", [$needle])
                    ->orWhereRaw("lower(products.short_description) like ? escape '!'", [$needle])
                    ->orWhereHas('category', function (Builder $category) use ($needle): void {
                        $category->whereRaw("lower(name) like ? escape '!'", [$needle]);
                    });
            });
        }

        $priceColumn = $this->priceColumn($filters);

        if (is_numeric($filters['minPrice'] ?? null)) {
            $query->where($priceColumn, '>=', (float) $filters['minPrice']);
        }

        if (is_numeric($filters['maxPrice'] ?? null)) {
            $query->where($priceColumn, '<=', (float) $filters['maxPrice']);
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

    /**
     * minPrice/maxPrice and price sorting use the NPR prices when `currency=NPR`.
     *
     * @param  array<string, mixed>  $filters
     */
    private function priceColumn(array $filters): string
    {
        return strtoupper((string) $this->stringValue($filters['currency'] ?? null)) === 'NPR' ? 'price_npr' : 'price';
    }

    private function applySort(Builder $query, mixed $sort, string $priceColumn): void
    {
        match ($this->stringValue($sort)) {
            'newest' => $query->orderByDesc('is_new_arrival'),
            'bestseller' => $query->orderByDesc('is_bestseller'),
            'price_asc' => $query->orderBy($priceColumn),
            'price_desc' => $query->orderByDesc($priceColumn),
            'rating' => $query->orderByDesc('rating'),
            default => null,
        };

        $this->naturalOrder($query);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function isNaturalOrder(array $filters): bool
    {
        return ! in_array($this->stringValue($filters['sort'] ?? null), ['newest', 'bestseller', 'price_asc', 'price_desc', 'rating'], true)
            && ! is_numeric($filters['minPrice'] ?? null)
            && ! is_numeric($filters['maxPrice'] ?? null)
            && ! is_numeric($filters['minRating'] ?? null);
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
