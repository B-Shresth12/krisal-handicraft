<?php

namespace Tests\Feature\Api;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReviewStatus;
use App\Events\OrderCancelled;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CustomerOrdersAndReviewsApiTest extends TestCase
{
    use FreshAuthPerRequest, RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        ShippingMethod::factory()->create([
            'shipping_zone_id' => ShippingZone::factory()->worldwide()->create()->id,
            'code' => 'standard', 'price' => 15, 'free_threshold' => 100,
        ]);

        $this->product = Product::factory()->create(['public_id' => '4491026831', 'price' => 40, 'stock_quantity' => 10, 'name' => 'Octave Bowl']);
    }

    private function bearer(Customer $customer): array
    {
        return ['Authorization' => 'Bearer '.$customer->createToken('storefront', ['customer'])->plainTextToken];
    }

    private function placeOrder(array $auth, int $quantity = 2, ?string $coupon = null): string
    {
        return $this->postJson('/api/v1/orders', [
            'items' => [['productId' => '4491026831', 'quantity' => $quantity]],
            'couponCode' => $coupon,
            'paymentMethod' => 'cod',
            'currency' => 'NPR',
            'shippingAddress' => [
                'fullName' => 'Bijay Shrestha', 'email' => 'bijay@example.com', 'phone' => '9841000000',
                'address' => 'Thamel Marg 12', 'city' => 'Kathmandu', 'province' => 'Bagmati Province',
                'postalCode' => '44600', 'country' => 'Nepal',
            ],
            'useShippingForBilling' => true,
        ], $auth)->assertCreated()->json('order.orderReference');
    }

    public function test_unverified_customers_get_403_on_orders_and_reviews(): void
    {
        $auth = $this->bearer(Customer::factory()->registered(verified: false)->create());

        $this->getJson('/api/v1/me/orders', $auth)->assertForbidden()->assertExactJson([
            'message' => 'Please verify your email to view your orders.', 'code' => 'email_unverified', 'source' => 'LARAVEL_API',
        ]);
        $this->postJson('/api/v1/products/4491026831/reviews', ['rating' => 5, 'comment' => 'Wonderful bowl'], $auth)
            ->assertForbidden()->assertJsonPath('code', 'email_unverified');
        $this->getJson('/api/v1/me/orders')->assertUnauthorized();
    }

    public function test_history_is_paginated_newest_first_and_isolated(): void
    {
        $customer = Customer::factory()->registered()->create();
        $auth = $this->bearer($customer);

        $first = $this->placeOrder($auth, 1);
        $this->travel(1)->minutes();
        $second = $this->placeOrder($auth, 3);
        $this->placeOrder($this->bearer(Customer::factory()->registered()->create()));

        $page = $this->getJson('/api/v1/me/orders?perPage=1', $auth)->assertOk();
        $page->assertExactJsonStructure([
            'orders' => [['orderReference', 'createdAt', 'status', 'statusCode', 'paymentStatus', 'paymentMethod', 'currency', 'itemCount', 'total', 'totalNpr']],
            'meta' => ['currentPage', 'lastPage', 'perPage', 'total'],
            'source',
        ])
            ->assertJsonPath('orders.0.orderReference', $second)
            ->assertJsonPath('orders.0.itemCount', 3)
            ->assertJsonPath('orders.0.total', 120)
            ->assertJsonPath('meta', ['currentPage' => 1, 'lastPage' => 2, 'perPage' => 1, 'total' => 2]);

        $this->getJson('/api/v1/me/orders?perPage=1&page=2', $auth)->assertJsonPath('orders.0.orderReference', $first);
        $this->getJson('/api/v1/me/orders?perPage=51', $auth)->assertStatus(422);

        $other = Order::query()->where('customer_id', '!=', $customer->id)->sole()->reference;
        $this->getJson("/api/v1/me/orders/{$other}", $auth)->assertNotFound();
        $this->getJson("/api/v1/me/orders/{$first}", $auth)->assertOk()
            ->assertJsonPath('order.orderReference', $first)
            ->assertJsonPath('canCancel', true);
    }

    public function test_cancel_restores_stock_once_and_unwinds_coupon_and_payment(): void
    {
        Event::fake([OrderCancelled::class]);
        $coupon = Coupon::factory()->create(['code' => 'KRISAL10', 'value' => 10]);
        $auth = $this->bearer(Customer::factory()->registered()->create());
        $reference = $this->placeOrder($auth, 3, 'KRISAL10');
        $this->assertSame(7, $this->product->fresh()->stock_quantity);

        $this->postJson("/api/v1/me/orders/{$reference}/cancel", [], $auth)->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('order.statusCode', 'cancelled')
            ->assertJsonPath('order.status', 'Order Cancelled');

        $this->assertSame(10, $this->product->fresh()->stock_quantity);
        $this->assertSame(0, $coupon->fresh()->used_count);
        $payment = Order::query()->sole()->payments()->sole();
        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertSame('order cancelled', $payment->failure_reason);
        $this->assertSame(1, StockMovement::query()->where('reason', 'order_cancelled')->count());
        Event::assertDispatchedTimes(OrderCancelled::class, 1);

        $this->postJson("/api/v1/me/orders/{$reference}/cancel", [], $auth)->assertStatus(409)->assertExactJson([
            'message' => 'This order can no longer be cancelled.', 'code' => 'order_not_cancellable', 'source' => 'LARAVEL_API',
        ]);
        $this->assertSame(10, $this->product->fresh()->stock_quantity);
    }

    public function test_cancel_is_blocked_once_paid_or_processing(): void
    {
        $auth = $this->bearer(Customer::factory()->registered()->create());
        $paid = $this->placeOrder($auth);
        $processing = $this->placeOrder($auth);

        Order::query()->where('reference', $paid)->update(['payment_status' => PaymentStatus::Paid->value]);
        Order::query()->where('reference', $processing)->update(['status' => OrderStatus::Processing->value]);

        $this->getJson("/api/v1/me/orders/{$paid}", $auth)->assertJsonPath('canCancel', false);
        $this->postJson("/api/v1/me/orders/{$paid}/cancel", [], $auth)->assertStatus(409);
        $this->postJson("/api/v1/me/orders/{$processing}/cancel", [], $auth)->assertStatus(409);
        $this->assertSame(6, $this->product->fresh()->stock_quantity);
    }

    public function test_review_submit_is_pending_unique_and_sanitised(): void
    {
        $customer = Customer::factory()->registered()->create(['name' => 'Bijay Kumar Shrestha']);
        $auth = $this->bearer($customer);

        $this->postJson('/api/v1/products/4491026831/reviews', ['rating' => 6, 'comment' => '<b>short</b>'], $auth)
            ->assertStatus(422)->assertJsonStructure(['errors' => ['rating', 'comment']]);

        $response = $this->postJson('/api/v1/products/4491026831/reviews', ['rating' => 5, 'comment' => '  <script>x</script>Beautiful <b>tone</b>, love it  '], $auth)
            ->assertCreated();

        $response->assertExactJsonStructure(['review' => ['id', 'author', 'date', 'rating', 'comment', 'productTitle', 'status'], 'message', 'source'])
            ->assertJsonPath('review.author', 'Bijay S.')
            ->assertJsonPath('review.comment', 'xBeautiful tone, love it')
            ->assertJsonPath('review.status', 'pending')
            ->assertJsonPath('review.productTitle', 'Octave Bowl')
            ->assertJsonPath('review.date', now()->format('d M, Y'))
            ->assertJsonPath('message', 'Thank you! Your review will appear after moderation.');

        $review = Review::query()->sole();
        $this->assertSame('storefront', $review->source->value);
        $this->assertSame($customer->id, $review->customer_id);

        $this->postJson('/api/v1/products/4491026831/reviews', ['rating' => 4, 'comment' => 'Second thoughts here'], $auth)
            ->assertStatus(422)->assertJsonStructure(['errors' => ['review']]);
        $this->postJson('/api/v1/products/missing/reviews', ['rating' => 4, 'comment' => 'Second thoughts here'], $auth)->assertNotFound();

        $this->getJson('/api/v1/me/reviews', $auth)->assertOk()->assertJsonPath('reviews.0.status', 'pending');
    }

    public function test_only_approved_reviews_are_listed_with_a_summary(): void
    {
        $original = ['rating' => $this->product->rating, 'review_count' => $this->product->review_count];

        foreach ([5, 5, 5, 4, 1] as $rating) {
            Review::factory()->create(['product_id' => $this->product->id, 'rating' => $rating, 'status' => ReviewStatus::Approved]);
        }

        Review::factory()->create(['product_id' => $this->product->id, 'rating' => 1, 'status' => ReviewStatus::Pending]);

        $response = $this->getJson('/api/v1/products/4491026831/reviews?perPage=2')->assertOk();
        $response->assertExactJsonStructure([
            'reviews' => ['*' => ['id', 'author', 'date', 'rating', 'comment', 'productTitle']],
            'meta' => ['currentPage', 'lastPage', 'perPage', 'total'],
            'summary' => ['average', 'count', 'distribution'],
            'source',
        ])
            ->assertJsonCount(2, 'reviews')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('summary.average', 4)
            ->assertJsonPath('summary.count', 5)
            ->assertJsonPath('summary.distribution', ['5' => 3, '4' => 1, '3' => 0, '2' => 0, '1' => 1]);

        $this->assertStringContainsString('"distribution":{"5":3,"4":1,"3":0,"2":0,"1":1}', $response->getContent());
        $this->assertSame($original['review_count'], $this->product->fresh()->review_count);

        $this->getJson('/api/v1/products/missing/reviews')->assertNotFound()
            ->assertExactJson(['reviews' => [], 'message' => 'Product not found.', 'source' => 'LARAVEL_API']);
    }

    public function test_purchase_gate_when_enabled(): void
    {
        config(['shop.reviews_require_purchase' => true]);
        $auth = $this->bearer(Customer::factory()->registered()->create());

        $this->postJson('/api/v1/products/4491026831/reviews', ['rating' => 5, 'comment' => 'Wonderful bowl'], $auth)
            ->assertStatus(422)->assertJsonStructure(['errors' => ['review']]);

        $this->placeOrder($auth);

        $this->postJson('/api/v1/products/4491026831/reviews', ['rating' => 5, 'comment' => 'Wonderful bowl'], $auth)->assertCreated();
    }
}
