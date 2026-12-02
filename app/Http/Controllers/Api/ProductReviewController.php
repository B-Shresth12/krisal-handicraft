<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ReviewResource;
use App\Models\Review;
use App\Services\ProductCatalogService;
use App\Services\ReviewService;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductReviewController extends Controller
{
    public function __construct(
        private readonly CatalogCache $cache,
        private readonly ProductCatalogService $catalog,
        private readonly ReviewService $reviews,
    ) {}

    public function index(Request $request, string $idOrSlug): JsonResponse
    {
        return $this->cache->respond('products.reviews', ['id' => $idOrSlug, 'page' => $request->query('page'), 'perPage' => $request->query('perPage')], fn (): JsonResponse => $this->indexUncached($request, $idOrSlug));
    }

    private function indexUncached(Request $request, string $idOrSlug): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $product = $this->catalog->findLight($idOrSlug);

        if ($product === null) {
            return ApiResponse::envelope(['reviews' => [], 'message' => 'Product not found.'], 404);
        }

        $page = Review::query()->approved()
            ->where('product_id', $product->id)
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->paginate((int) ($data['perPage'] ?? 10), ['*'], 'page', (int) ($data['page'] ?? 1));

        // Every row belongs to the product already loaded; no extra query.
        $page->getCollection()->each->setRelation('product', $product);

        return ApiResponse::make([
            'reviews' => ReviewResource::collection($page->getCollection())->resolve($request),
            'meta' => ApiResponse::meta($page),
            'summary' => $this->reviews->summary($product),
        ]);
    }

    public function store(Request $request, string $idOrSlug): JsonResponse
    {
        $request->merge([
            'comment' => is_string($request->input('comment')) ? trim(strip_tags($request->input('comment'))) : $request->input('comment'),
        ]);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $product = $this->catalog->findLight($idOrSlug);

        if ($product === null) {
            return ApiResponse::error('Product not found.', 404);
        }

        $review = $this->reviews->submit($request->user('customer'), $product, (int) $data['rating'], $data['comment']);

        return ApiResponse::make([
            'review' => $this->withStatus($review, $request),
            'message' => 'Thank you! Your review will appear after moderation.',
        ], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $reviews = Review::query()->with('product')
            ->where('customer_id', $request->user('customer')->id)
            ->orderByDesc('id')
            ->get();

        return ApiResponse::make([
            'reviews' => $reviews->map(fn (Review $review): array => $this->withStatus($review, $request))->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function withStatus(Review $review, Request $request): array
    {
        $review->loadMissing('product');

        return [...ReviewResource::make($review)->resolve($request), 'status' => $review->status->value];
    }
}
