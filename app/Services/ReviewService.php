<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ReviewSource;
use App\Enums\ReviewStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Storefront reviews: submitted as pending (moderated in Filament), one per
 * customer and product. The product's stored rating/review_count are left
 * alone; the summary is computed from approved reviews.
 */
class ReviewService
{
    private const DUPLICATE = 'You have already reviewed this product.';

    public function submit(Customer $customer, Product $product, int $rating, string $comment): Review
    {
        if (config('shop.reviews_require_purchase') && ! $this->hasPurchased($customer, $product)) {
            throw ValidationException::withMessages(['review' => 'Only customers who bought this product can review it.']);
        }

        if (Review::query()->where('customer_id', $customer->id)->where('product_id', $product->id)->exists()) {
            throw ValidationException::withMessages(['review' => self::DUPLICATE]);
        }

        try {
            return Review::query()->create([
                'product_id' => $product->id,
                'customer_id' => $customer->id,
                'product_title' => $product->name,
                'product_public_id' => $product->public_id,
                'author_name' => self::authorName((string) $customer->name),
                'rating' => $rating,
                'comment' => $comment,
                'reviewed_at' => today(),
                'status' => ReviewStatus::Pending,
                'source' => ReviewSource::Storefront,
                'is_featured' => false,
                'sort_order' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['review' => self::DUPLICATE]);
        }
    }

    /**
     * "Bijay Shrestha" => "Bijay S."; a single name is kept as is.
     */
    public static function authorName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: ['Customer'];

        if (count($parts) === 1) {
            return $parts[0];
        }

        return $parts[0].' '.mb_strtoupper(mb_substr(end($parts), 0, 1)).'.';
    }

    /**
     * @return array{average: float, count: int, distribution: array<string, int>}
     */
    public function summary(Product $product): array
    {
        $counts = Review::query()->approved()->where('product_id', $product->id)
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $distribution = [];
        $count = 0;
        $sum = 0;

        foreach ([5, 4, 3, 2, 1] as $stars) {
            $total = (int) ($counts[$stars] ?? 0);
            $distribution[(string) $stars] = $total;
            $count += $total;
            $sum += $stars * $total;
        }

        return [
            'average' => $count > 0 ? round($sum / $count, 1) : 0.0,
            'count' => $count,
            'distribution' => $distribution,
        ];
    }

    private function hasPurchased(Customer $customer, Product $product): bool
    {
        return Order::query()
            ->where('customer_id', $customer->id)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereHas('items', fn ($items) => $items->where('product_id', $product->id))
            ->exists();
    }
}
