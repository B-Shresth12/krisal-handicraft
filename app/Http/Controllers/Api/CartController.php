<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CartItemsRequest;
use App\Http\Requests\Api\QuoteRequest;
use App\Models\Cart;
use App\Rules\KnownCountry;
use App\Services\CartService;
use App\Services\OrderPricingService;
use App\Support\ApiResponse;
use App\Support\Requester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(
        private readonly OrderPricingService $pricing,
        private readonly CartService $carts,
    ) {}

    public function quote(QuoteRequest $request): JsonResponse
    {
        return ApiResponse::make(
            $this->pricing->quote($request->validated()),
        );
    }

    public function show(Request $request): JsonResponse
    {
        // A plain read: the cart was just loaded, so no refresh() is needed.
        return ApiResponse::make($this->carts->present($this->carts->find(Requester::fromRequest($request))));
    }

    public function addItem(CartItemsRequest $request): JsonResponse
    {
        $cart = $this->cart($request);
        $this->carts->add(
            $cart,
            $request->validated('productId'),
            (string) $request->validated('color'),
            (string) $request->validated('size'),
            (int) ($request->validated('quantity') ?? 1),
        );

        return $this->respond($cart, 201);
    }

    public function updateItem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lineId' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:0', 'max:'.Cart::MAX_LINE_QUANTITY],
        ]);

        $cart = $this->cart($request);
        $this->carts->update($cart, $data['lineId'], (int) $data['quantity']);

        return $this->respond($cart);
    }

    public function removeItem(Request $request): JsonResponse
    {
        $data = $request->validate(['lineId' => ['required', 'string', 'max:255']]);

        $cart = $this->cart($request);
        $this->carts->remove($cart, $data['lineId']);

        return $this->respond($cart);
    }

    public function clear(Request $request): JsonResponse
    {
        $cart = $this->carts->find(Requester::fromRequest($request));

        if ($cart !== null) {
            $this->carts->clear($cart);
        }

        return $this->respond($cart);
    }

    public function applyCoupon(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:100']]);

        $cart = $this->cart($request);
        $this->carts->applyCoupon($cart, trim($data['code']));

        return $this->respond($cart);
    }

    public function removeCoupon(Request $request): JsonResponse
    {
        $cart = $this->carts->find(Requester::fromRequest($request));

        if ($cart !== null) {
            $this->carts->removeCoupon($cart);
        }

        return $this->respond($cart);
    }

    public function shipping(Request $request): JsonResponse
    {
        $data = $request->validate([
            'deliveryMethod' => ['required', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:120', new KnownCountry],
        ]);

        $cart = $this->cart($request);
        $this->carts->setShipping($cart, $data['deliveryMethod'], $data['country'] ?? null);

        return $this->respond($cart);
    }

    public function merge(Request $request): JsonResponse
    {
        $guestToken = Requester::requireGuestToken($request);
        $cart = $this->cart($request);
        $this->carts->merge($cart, $guestToken);

        return $this->respond($cart);
    }

    public function import(CartItemsRequest $request): JsonResponse
    {
        $cart = $this->cart($request);
        $this->carts->import($cart, $request->validated('items'));

        return $this->respond($cart);
    }

    private function cart(Request $request): Cart
    {
        return $this->carts->find(Requester::fromRequest($request), create: true);
    }

    private function respond(?Cart $cart, int $status = 200): JsonResponse
    {
        return ApiResponse::make($this->carts->present($cart?->refresh()), $status);
    }
}
