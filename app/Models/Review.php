<?php

namespace App\Models;

use App\Enums\ReviewSource;
use App\Enums\ReviewStatus;
use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'source_ref',
    'product_id',
    'customer_id',
    'product_title',
    'product_public_id',
    'author_name',
    'rating',
    'title',
    'comment',
    'reviewed_at',
    'status',
    'source',
    'is_featured',
    'sort_order',
])]
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'reviewed_at' => 'date',
            'status' => ReviewStatus::class,
            'source' => ReviewSource::class,
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * products.rating/review_count are derived from approved reviews (KH-13).
     */
    protected static function booted(): void
    {
        $sync = function (Review $review): void {
            self::syncProductRating($review->product_id);

            if ($review->wasChanged('product_id')) {
                self::syncProductRating($review->getOriginal('product_id'));
            }
        };

        static::saved($sync);
        static::deleted($sync);
    }

    public static function syncProductRating(?int $productId): void
    {
        if ($productId === null) {
            return;
        }

        $stats = static::query()->approved()->where('product_id', $productId)
            ->selectRaw('count(*) as total, avg(rating) as average')
            ->first();

        // Query-builder write: no ProductObserver stock logging; the Review save already bumps CatalogCache.
        Product::withTrashed()->whereKey($productId)->update([
            'rating' => round((float) $stats->average, 1),
            'review_count' => (int) $stats->total,
        ]);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', ReviewStatus::Approved->value);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }
}
