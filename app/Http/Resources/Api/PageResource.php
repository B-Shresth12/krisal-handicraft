<?php

namespace App\Http\Resources\Api;

use App\Models\Page;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Page
 */
class PageResource extends JsonResource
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
            'slug' => $this->resource->slug,
            'title' => $this->resource->title,
            // toHtml() sanitizes: the storefront injects this string as raw HTML.
            'content' => filled($this->resource->content)
                ? RichContentRenderer::make($this->resource->content)->fileAttachmentsDisk('public')->toHtml()
                : '',
        ];
    }
}
