<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WishlistService;
use App\Support\ApiResponse;
use App\Support\Requester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function __construct(private readonly WishlistService $wishlists) {}

    public function show(Request $request): JsonResponse
    {
        return $this->respond(Requester::fromRequest($request));
    }

    public function add(Request $request): JsonResponse
    {
        $data = $request->validate(['productId' => ['required', 'string', 'max:100']]);
        $requester = Requester::fromRequest($request);
        $this->wishlists->add($requester, $data['productId']);

        return $this->respond($requester);
    }

    public function remove(Request $request, string $productId): JsonResponse
    {
        $requester = Requester::fromRequest($request);
        $this->wishlists->remove($requester, $productId);

        return $this->respond($requester);
    }

    public function clear(Request $request): JsonResponse
    {
        $requester = Requester::fromRequest($request);
        $this->wishlists->clear($requester);

        return $this->respond($requester);
    }

    public function merge(Request $request): JsonResponse
    {
        $guestToken = Requester::requireGuestToken($request);
        $requester = Requester::fromRequest($request);
        $this->wishlists->merge($requester, $guestToken);

        return $this->respond($requester);
    }

    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['present', 'array', 'max:200'],
            'ids.*' => ['string', 'max:100'],
        ]);

        $requester = Requester::fromRequest($request);
        $this->wishlists->sync($requester, $data['ids']);

        return $this->respond($requester);
    }

    private function respond(Requester $requester): JsonResponse
    {
        return ApiResponse::make($this->wishlists->present($requester));
    }
}
