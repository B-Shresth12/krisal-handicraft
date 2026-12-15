<?php

namespace App\Models;

use App\Enums\StockStatus;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'public_id',
    'slug',
    'name',
    'short_description',
    'description',
    'price',
    'price_npr',
    'compare_at_price',
    'compare_at_price_npr',
    'category_id',
    'stock_quantity',
    'rating',
    'review_count',
    'is_bestseller',
    'is_new_arrival',
    'is_active',
    'sort_order',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Next storefront id in the `kh-00001` sequence (lowercase: cart line ids lowercase the product id).
     */
    public static function nextPublicId(): string
    {
        $highest = static::withTrashed()
            ->where('public_id', 'like', 'kh-%')
            ->pluck('public_id')
            ->map(fn (string $id): int => (int) substr($id, 3))
            ->max() ?? 0;

        return sprintf('kh-%05d', $highest + 1);
    }

    protected static function booted(): void
    {
        // The admin hides the product price once sizes are added; the sizes
        // saved right after set it (syncFromSizes).
        static::creating(function (Product $product): void {
            $product->price ??= 0;
            $product->price_npr ??= 0;
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'price_npr' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'compare_at_price_npr' => 'decimal:2',
            'rating' => 'decimal:1',
            'stock_quantity' => 'integer',
            'review_count' => 'integer',
            'is_bestseller' => 'boolean',
            'is_new_arrival' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class)->using(CollectionProduct::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class);
    }

    /**
     * The image shown in listings: the first one by sort order.
     */
    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->ofMany([
            'sort_order' => 'min',
            'id' => 'min',
        ]);
    }

    public function colors(): HasMany
    {
        return $this->hasMany(ProductColor::class);
    }

    public function sizes(): HasMany
    {
        return $this->hasMany(ProductSize::class);
    }

    public function specifications(): HasMany
    {
        return $this->hasMany(ProductSpecification::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * The size a cart line refers to (matched like the option check, case
     * insensitive), or null for a product without sizes or an unknown size.
     */
    public function variant(string $size): ?ProductSize
    {
        $size = mb_strtolower(trim($size));

        return $this->sizes->first(fn (ProductSize $option): bool => mb_strtolower((string) $option->label) === $size);
    }

    /**
     * A product with sizes shows its lowest size price and its summed stock,
     * so listings, price filters and low-stock badges keep reading the
     * product columns. Written without model events: stock movements are
     * logged per size.
     */
    public static function syncFromSizes(int $productId): void
    {
        $totals = ProductSize::query()->where('product_id', $productId)->toBase()
            ->selectRaw('count(*) as sizes, min(price) as price, min(price_npr) as price_npr, sum(stock_quantity) as stock')
            ->first();

        if ((int) $totals->sizes === 0) {
            return;
        }

        static::withTrashed()->whereKey($productId)->update([
            'price' => $totals->price,
            'price_npr' => $totals->price_npr,
            'stock_quantity' => (int) $totals->stock,
        ]);
    }

    /**
     * The stock status is derived from the quantity so it cannot drift.
     */
    protected function stockStatus(): Attribute
    {
        return Attribute::get(fn (): StockStatus => StockStatus::forQuantity((int) $this->stock_quantity));
    }
}
