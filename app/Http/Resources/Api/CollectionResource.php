<?php

namespace App\Http\Resources\Api;

use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Collection
 */
class CollectionResource extends JsonResource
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
            'id' => $this->resource->slug,
            'slug' => $this->resource->slug,
            'name' => $this->resource->name,
            'description' => (string) $this->resource->description,
            'image' => $this->image(),
            'itemCount' => (int) $this->resource->item_count,
        ];
    }

    private function image(): string
    {
        $path = $this->resource->image_path ?: $this->resource->fallback_image;

        return filled($path) ? Storage::disk('public')->url($path) : '';
    }
}
