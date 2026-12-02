<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CollectionResource;
use App\Services\StorefrontContentService;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollectionController extends Controller
{
    public function __construct(
        private readonly StorefrontContentService $content,
        private readonly CatalogCache $cache,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->cache->respond('collections.index', ['featured' => $request->boolean('featured')], fn (): JsonResponse => $this->indexUncached($request));
    }

    private function indexUncached(Request $request): JsonResponse
    {
        return ApiResponse::make([
            'collections' => CollectionResource::collection(
                $this->content->collections($request->boolean('featured')),
            )->resolve($request),
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        return $this->cache->respond('collections.show', ['slug' => $slug], fn (): JsonResponse => $this->showUncached($request, $slug));
    }

    private function showUncached(Request $request, string $slug): JsonResponse
    {
        $collection = $this->content->collection($slug);

        if ($collection === null) {
            return ApiResponse::envelope([
                'collection' => null,
                'message' => 'Collection not found.',
            ], 404);
        }

        return ApiResponse::make([
            'collection' => CollectionResource::make($collection)->resolve($request),
        ]);
    }
}
