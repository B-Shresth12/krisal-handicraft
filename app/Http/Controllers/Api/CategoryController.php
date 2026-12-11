<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CategoryResource;
use App\Services\StorefrontContentService;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(
        private readonly StorefrontContentService $content,
        private readonly CatalogCache $cache,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->cache->respond('categories.index', ['featured' => $request->boolean('featured')], fn (): JsonResponse => $this->indexUncached($request));
    }

    private function indexUncached(Request $request): JsonResponse
    {
        return ApiResponse::make([
            'categories' => [
                CategoryResource::allCategory(),
                ...CategoryResource::collection($this->content->categories($request->boolean('featured')))->resolve($request),
            ],
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        return $this->cache->respond('categories.show', ['slug' => $slug], fn (): JsonResponse => $this->showUncached($request, $slug));
    }

    private function showUncached(Request $request, string $slug): JsonResponse
    {
        if ($slug === 'all') {
            return ApiResponse::make([
                'category' => CategoryResource::allCategory(),
            ]);
        }

        $category = $this->content->category($slug);

        if ($category === null) {
            return ApiResponse::envelope([
                'category' => null,
                'message' => 'Category not found.',
            ], 404);
        }

        return ApiResponse::make([
            'category' => CategoryResource::make($category)->resolve($request),
        ]);
    }
}
