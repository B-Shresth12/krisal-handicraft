<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ProductResource;
use App\Models\Product;
use App\Services\ProductCatalogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ProductController extends Controller
{
    public function __construct(private readonly ProductCatalogService $catalog) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->catalog->search($request->only([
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
        ]));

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
        return $this->collectionResponse(
            $request,
            $this->catalog->featured($this->catalog->limit($request->query('limit'), 4)),
        );
    }

    public function bestsellers(Request $request): JsonResponse
    {
        return $this->collectionResponse(
            $request,
            $this->catalog->bestsellers($this->catalog->limit($request->query('limit'), 4)),
        );
    }

    public function newArrivals(Request $request): JsonResponse
    {
        return $this->collectionResponse(
            $request,
            $this->catalog->newArrivals($this->catalog->limit($request->query('limit'), 4)),
        );
    }

    public function related(Request $request, string $idOrSlug): JsonResponse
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
     * @param  Collection<int, Product>  $products
     */
    private function collectionResponse(Request $request, $products): JsonResponse
    {
        return ApiResponse::make([
            'products' => ProductResource::collection($products)->resolve($request),
        ]);
    }
}
