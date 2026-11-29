<?php

namespace App\Http\Resources\Api;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Review
 */
class ReviewResource extends JsonResource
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
        return [
            'id' => 'rev-'.$this->resource->id,
            'author' => (string) $this->resource->author_name,
            'date' => $this->resource->reviewed_at?->format('d M, Y') ?? '',
            'rating' => (int) $this->resource->rating,
            'comment' => (string) $this->resource->comment,
            'productTitle' => (string) ($this->resource->product_title ?: $this->resource->product?->name),
        ];
    }
}
