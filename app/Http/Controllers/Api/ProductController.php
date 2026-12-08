<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ProductResource;
use App\Models\Product;
use App\Services\ProductCatalogService;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use App\Support\ClientCurrency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductCatalogService $catalog,
        private readonly CatalogCache $cache,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->respond($request, 'products.index', $request->only(['category', 'collection', 'search', 'minPrice', 'maxPrice', 'minRating', 'inStockOnly', 'sort', 'ids', 'limit', 'page', 'perPage']), fn (): JsonResponse => $this->indexUncached($request));
    }

    private function indexUncached(Request $request): JsonResponse
    {
        $result = $this->catalog->search([...$request->only([
            'category',
            'collection',
            'search',
            'minPrice',
            'maxPrice',
            'minRating',
            'inStockOnly',
            'sort',
            'ids',
            'limit',
            'page',
            'perPage',
        ]), 'currency' => ClientCurrency::for($request)->value]);

        $payload = [
            'products' => ProductResource::collection($result['products'])->resolve($request),
            'total' => $result['total'],
        ];

        // Additive: only present when the client asked for page/perPage.
        if ($result['meta'] !== null) {
            $payload['meta'] = $result['meta'];
        }

        return ApiResponse::make($payload);
    }

    public function show(Request $request, string $idOrSlug): JsonResponse
    {
        return $this->respond($request, 'products.show', ['id' => $idOrSlug], fn (): JsonResponse => $this->showUncached($request, $idOrSlug));
    }

    private function showUncached(Request $request, string $idOrSlug): JsonResponse
    {
        $product = $this->catalog->find($idOrSlug);

        if ($product === null) {
            return ApiResponse::envelope([
                'product' => null,
                'message' => 'Product not found.',
            ], 404);
        }

        return ApiResponse::make([
            'product' => ProductResource::make($product)->resolve($request),
        ]);
    }

    public function featured(Request $request): JsonResponse
    {
        return $this->respond($request, 'products.featured', ['limit' => $this->catalog->limit($request->query('limit'), 4)], fn (): JsonResponse => $this->featuredUncached($request));
    }

    private function featuredUncached(Request $request): JsonResponse
    {
        return $this->collectionResponse(
            $request,
            $this->catalog->featured($this->catalog->limit($request->query('limit'), 4)),
        );
    }

    public function bestsellers(Request $request): JsonResponse
    {
        return $this->respond($request, 'products.bestsellers', ['limit' => $this->catalog->limit($request->query('limit'), 4)], fn (): JsonResponse => $this->bestsellersUncached($request));
    }

    private function bestsellersUncached(Request $request): JsonResponse
    {
        return $this->collectionResponse(
            $request,
            $this->catalog->bestsellers($this->catalog->limit($request->query('limit'), 4)),
        );
    }

    public function newArrivals(Request $request): JsonResponse
    {
        return $this->respond($request, 'products.new-arrivals', ['limit' => $this->catalog->limit($request->query('limit'), 4)], fn (): JsonResponse => $this->newArrivalsUncached($request));
    }

    private function newArrivalsUncached(Request $request): JsonResponse
    {
        return $this->collectionResponse(
            $request,
            $this->catalog->newArrivals($this->catalog->limit($request->query('limit'), 4)),
        );
    }

    public function related(Request $request, string $idOrSlug): JsonResponse
    {
        return $this->respond($request, 'products.related', ['id' => $idOrSlug, 'limit' => $this->catalog->limit($request->query('limit'), 4)], fn (): JsonResponse => $this->relatedUncached($request, $idOrSlug));
    }

    private function relatedUncached(Request $request, string $idOrSlug): JsonResponse
    {
        $product = $this->catalog->findLight($idOrSlug);

        if ($product === null) {
            return ApiResponse::envelope([
                'products' => [],
                'message' => 'Product not found.',
            ], 404);
        }

        return $this->collectionResponse(
            $request,
            $this->catalog->related($product, $this->catalog->limit($request->query('limit'), 4)),
        );
    }

    /**
     * Cached per visitor currency: prices are sent in NPR or USD only.
     *
     * @param  array<string, mixed>  $params
     * @param  \Closure(): JsonResponse  $build
     */
    private function respond(Request $request, string $endpoint, array $params, \Closure $build): JsonResponse
    {
        return $this->cache->respond($endpoint, [...$params, 'currency' => ClientCurrency::for($request)->value], $build);
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    private function collectionResponse(Request $request, $products): JsonResponse
    {
        return ApiResponse::make([
            'products' => ProductResource::collection($products)->resolve($request),
        ]);
    }
}
