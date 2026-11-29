<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ReviewResource;
use App\Services\StorefrontContentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct(private readonly StorefrontContentService $content) {}

    public function index(Request $request): JsonResponse
    {
        $limit = $request->query('limit');

        $limit = is_numeric($limit) ? max(1, min(100, (int) $limit)) : 100;

        return ApiResponse::make([
            'reviews' => ReviewResource::collection(
                $this->content->reviews($request->boolean('featured'), $limit),
            )->resolve($request),
        ]);
    }
}
