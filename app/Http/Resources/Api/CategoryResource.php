<?php

namespace App\Http\Resources\Api;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * @var string|null
     */
    public static $wrap = null;

    /**
     * The pseudo-category that always comes first in the list.
     *
     * @return array<string, string>
     */
    public static function allCategory(): array
    {
        return [
            'id' => 'all',
            'name' => 'All Offerings',
            'slug' => 'all',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = [
            'id' => $this->resource->slug,
            'name' => $this->resource->name,
            'slug' => $this->resource->slug,
        ];

        if (filled($this->resource->description)) {
            $payload['description'] = $this->resource->description;
        }

        return $payload;
    }
}
