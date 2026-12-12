<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\PageResource;
use App\Services\StorefrontContentService;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function __construct(
        private readonly StorefrontContentService $content,
        private readonly CatalogCache $cache,
    ) {}

    public function show(Request $request, string $slug): JsonResponse
    {
        return $this->cache->respond('pages.show', ['slug' => $slug], fn (): JsonResponse => $this->showUncached($request, $slug));
    }

    private function showUncached(Request $request, string $slug): JsonResponse
    {
        $page = $this->content->page($slug);

        if ($page === null) {
            return ApiResponse::envelope([
                'page' => null,
                'message' => 'Page not found.',
            ], 404);
        }

        return ApiResponse::make([
            'page' => PageResource::make($page)->resolve($request),
        ]);
    }
}
