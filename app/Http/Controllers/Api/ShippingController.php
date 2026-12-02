<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ShippingMethodsRequest;
use App\Http\Resources\Api\ShippingMethodResource;
use App\Services\ShippingResolver;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;

class ShippingController extends Controller
{
    public function __construct(
        private readonly ShippingResolver $shipping,
        private readonly CatalogCache $cache,
    ) {}

    public function methods(ShippingMethodsRequest $request): JsonResponse
    {
        $response = $this->cache->respond('shipping.methods', ['country' => $request->validated('country')], fn (): JsonResponse => $this->methodsUncached($request));
        $response->headers->set('Vary', 'CF-IPCountry');

        return $response;
    }

    private function methodsUncached(ShippingMethodsRequest $request): JsonResponse
    {
        return ApiResponse::make([
            'methods' => ShippingMethodResource::collection(
                $this->shipping->methods($request->validated('country')),
            )->resolve(),
        ]);
    }
}
