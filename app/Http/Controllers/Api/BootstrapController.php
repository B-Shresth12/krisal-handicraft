<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StorefrontBootstrapService;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use App\Support\ClientCountry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends Controller
{
    public function __construct(private readonly StorefrontBootstrapService $bootstrap) {}

    public function __invoke(Request $request): JsonResponse
    {
        // The static part is cached; the currency block is per request.
        $response = CatalogCache::withEtag(ApiResponse::make(
            $this->bootstrap->build(ClientCountry::fromRequest($request)),
        ));
        $response->headers->set('Vary', 'CF-IPCountry');

        return $response;
    }
}
