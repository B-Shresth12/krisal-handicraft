<?php

namespace App\Http\Controllers\Api;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\OrderResource;
use App\Models\Order;
use App\Services\OrderCancellationService;
use App\Services\ProductCatalogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in (and verified) customer's own orders.
 */
class CustomerOrderController extends Controller
{
    public function __construct(private readonly ProductCatalogService $catalog) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $orders = $request->user('customer')->orders()
            ->withSum('items', 'quantity')
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate((int) ($data['perPage'] ?? 10), ['*'], 'page', (int) ($data['page'] ?? 1));

        return ApiResponse::make([
            'orders' => $orders->getCollection()->map(fn (Order $order): array => [
                'orderReference' => $order->reference,
                'createdAt' => $order->placed_at?->toIso8601String() ?? '',
                'status' => $order->status->statusLabel(),
                'statusCode' => $order->status->value,
                'paymentStatus' => $order->payment_status->value,
                'paymentMethod' => OrderResource::paymentMethod($order),
                'currency' => $order->display_currency->value,
                'itemCount' => (int) $order->items_sum_quantity,
                // Only in the currency the order was placed in.
                'total' => $order->display_currency === Currency::Npr ? (int) round((float) $order->total_npr) : (float) $order->total_usd,
            ])->all(),
            'meta' => ApiResponse::meta($orders),
        ]);
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        $order = $this->find($request, $reference);

        return ApiResponse::make([
            'order' => $this->present($order, $request),
            'canCancel' => $order->canBeCancelled(),
        ]);
    }

    public function cancel(Request $request, string $reference, OrderCancellationService $cancellation): JsonResponse
    {
        $order = $cancellation->cancel($this->find($request, $reference));

        return ApiResponse::make([
            'success' => true,
            'order' => $this->present($order, $request),
        ]);
    }

    private function find(Request $request, string $reference): Order
    {
        return $request->user('customer')->orders()->where('reference', $reference)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Order $order, Request $request): array
    {
        $order->load([
            'items.product' => fn ($query) => $this->catalog->withApiRelations($query),
        ]);

        return OrderResource::make($order)->resolve($request);
    }
}
