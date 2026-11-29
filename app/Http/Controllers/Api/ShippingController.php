<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ShippingMethodsRequest;
use App\Http\Resources\Api\ShippingMethodResource;
use App\Services\ShippingResolver;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ShippingController extends Controller
{
    public function __construct(private readonly ShippingResolver $shipping) {}

    public function methods(ShippingMethodsRequest $request): JsonResponse
    {
        return ApiResponse::make([
            'methods' => ShippingMethodResource::collection(
                $this->shipping->methods($request->validated('country')),
            )->resolve(),
        ]);
    }
}
