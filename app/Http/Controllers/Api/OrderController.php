<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PlaceOrderRequest;
use App\Http\Resources\Api\OrderResource;
use App\Models\Order;
use App\Services\PlaceOrderService;
use App\Services\ProductCatalogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(
        private readonly PlaceOrderService $orders,
        private readonly ProductCatalogService $catalog,
    ) {}

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $idempotencyKey = $data['idempotencyKey'] ?? null;
        unset($data['idempotencyKey']);

        $result = $this->orders->place($data, $idempotencyKey, $request->ip());

        return $this->receipt($result['order'], $request, $result['created'] ? 201 : 200);
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        $email = $request->query('email');

        if (! is_string($email) || trim($email) === '') {
            return ApiResponse::error('Order not found.', 404);
        }

        $order = Order::query()
            ->where('reference', $reference)
            ->whereHas('customer', function ($customer) use ($email): void {
                $customer->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))]);
            })
            ->first();

        if ($order === null) {
            return ApiResponse::error('Order not found.', 404);
        }

        return $this->receipt($order, $request, 200);
    }

    private function receipt(Order $order, Request $request, int $status): JsonResponse
    {
        $order->load([
            'items.product' => fn ($query) => $this->catalog->withApiRelations($query),
            'shippingMethod',
        ]);

        return ApiResponse::make([
            'success' => true,
            'order' => OrderResource::make($order)->resolve($request),
        ], $status);
    }
}
