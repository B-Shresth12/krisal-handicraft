<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\QuoteRequest;
use App\Services\OrderPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CartController extends Controller
{
    public function __construct(private readonly OrderPricingService $pricing) {}

    public function quote(QuoteRequest $request): JsonResponse
    {
        return ApiResponse::make(
            $this->pricing->quote($request->validated()),
        );
    }
}
