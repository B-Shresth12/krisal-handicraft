<?php

namespace Tests\Feature\Performance;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\Product;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\CountsQueries;
use Tests\TestCase;

/**
 * Temporary: prints cold query counts per endpoint to the file in env
 * PERF_BASELINE_OUT. Skipped unless that variable is set.
 */
class BaselineMeasureTest extends TestCase
{
    use BuildsCatalog, CountsQueries, RefreshDatabase;

    public function test_measure(): void
    {
        $out = getenv('PERF_BASELINE_OUT');

        if (! $out) {
            $this->markTestSkipped('measurement only');
        }

        $this->buildCatalog(20);
        $guest = ['X-Guest-Token' => '0b5a6f5e-8c7d-4e2a-9b1c-3d4e5f607182'];
        $customer = Customer::factory()->registered()->create();
        $token = ['Authorization' => 'Bearer '.$customer->createToken('storefront', ['customer'])->plainTextToken];

        $cart = Cart::query()->create(['token' => '0b5a6f5e-8c7d-4e2a-9b1c-3d4e5f607182']);
        foreach (Product::query()->limit(10)->get() as $p) {
            $cart->items()->create(['product_id' => $p->id, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 1]);
            WishlistItem::query()->insert(['guest_token' => '0b5a6f5e-8c7d-4e2a-9b1c-3d4e5f607182', 'product_id' => $p->id, 'created_at' => now()]);
        }

        $lines = fn (int $n) => collect(range(1, $n))->map(fn ($i) => ['lineId' => "l$i", 'productId' => 'p'.$i, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 1])->all();

        $order = fn (int $n) => [
            'items' => collect(range(1, $n))->map(fn ($i) => ['productId' => 'p'.$i, 'color' => 'Bronze', 'size' => 'Small', 'quantity' => 1])->all(),
            'paymentMethod' => 'cod', 'currency' => 'USD', 'useShippingForBilling' => true,
            'shippingAddress' => ['fullName' => 'Bijay Shrestha', 'email' => 'b@example.com', 'phone' => '9841000000', 'address' => 'Thamel Marg 12', 'city' => 'Kathmandu', 'province' => 'Bagmati', 'postalCode' => '44600', 'country' => 'Nepal'],
        ];

        $cases = [
            'GET /products' => fn () => $this->getJson('/api/v1/products'),
            'GET /products?category=x&sort=price_asc&inStockOnly=1&minPrice=1' => fn () => $this->getJson('/api/v1/products?category=x&sort=price_asc&inStockOnly=1&minPrice=1'),
            'GET /products?search=a' => fn () => $this->getJson('/api/v1/products?search=a'),
            'GET /products?ids=p3,p1' => fn () => $this->getJson('/api/v1/products?ids=p3,p1'),
            'GET /products/p1' => fn () => $this->getJson('/api/v1/products/p1'),
            'GET /products/p1/related' => fn () => $this->getJson('/api/v1/products/p1/related'),
            'GET /products/featured' => fn () => $this->getJson('/api/v1/products/featured'),
            'GET /products/bestsellers' => fn () => $this->getJson('/api/v1/products/bestsellers'),
            'GET /products/new-arrivals' => fn () => $this->getJson('/api/v1/products/new-arrivals'),
            'GET /categories' => fn () => $this->getJson('/api/v1/categories'),
            'GET /collections' => fn () => $this->getJson('/api/v1/collections'),
            'GET /reviews' => fn () => $this->getJson('/api/v1/reviews'),
            'GET /products/p1/reviews' => fn () => $this->getJson('/api/v1/products/p1/reviews'),
            'GET /bootstrap' => fn () => $this->getJson('/api/v1/bootstrap'),
            'GET /shipping/methods?country=NP' => fn () => $this->getJson('/api/v1/shipping/methods?country=NP'),
            'POST /cart/quote (1 line)' => fn () => $this->postJson('/api/v1/cart/quote', ['items' => $lines(1), 'couponCode' => 'X']),
            'POST /cart/quote (20 lines)' => fn () => $this->postJson('/api/v1/cart/quote', ['items' => $lines(20), 'couponCode' => 'X']),
            'GET /cart (10 lines)' => fn () => $this->getJson('/api/v1/cart', $guest),
            'GET /wishlist (10 items)' => fn () => $this->getJson('/api/v1/wishlist', $guest),
            'POST /orders (1 line)' => fn () => $this->postJson('/api/v1/orders', $order(1)),
            'POST /orders (10 lines)' => fn () => $this->postJson('/api/v1/orders', $order(10)),
            'GET /me/orders' => fn () => $this->getJson('/api/v1/me/orders', $token),
        ];

        $customer->forceFill(['email_verified_at' => now()])->save();
        $lines_out = [];

        foreach ($cases as $label => $case) {
            Cache::flush();
            $this->app['auth']->forgetGuards();
            $status = null;
            $count = $this->countQueries(function () use ($case, &$status) {
                $status = $case()->status();
            });
            $lines_out[] = sprintf('%-70s %3d queries (HTTP %d)', $label, $count, $status);
        }

        file_put_contents($out, implode("\n", $lines_out)."\n");
        $this->assertTrue(true);
    }
}
