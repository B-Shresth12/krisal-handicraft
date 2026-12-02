<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StorefrontBootstrapService;
use App\Support\ApiResponse;
use App\Support\ClientCountry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MetaController extends Controller
{
    /**
     * Liveness only: no database or dependency details are exposed.
     */
    public function health(): JsonResponse
    {
        return ApiResponse::make(['status' => 'ok', 'time' => now()->toIso8601String()]);
    }

    public function currency(Request $request, StorefrontBootstrapService $bootstrap): JsonResponse
    {
        return ApiResponse::make($bootstrap->currency(ClientCountry::fromRequest($request)));
    }
}
