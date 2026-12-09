<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Customer;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurgeQaDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_removes_qa_rows_restores_stock_and_keeps_real_data(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 10]);
        $qaProduct = Product::factory()->create(['name' => 'QA-TEST-Product Edited']);

        $real = Order::factory()->for(Customer::factory()->create(['name' => 'Real Buyer']))->create();
        $qa = Order::factory()->for(Customer::factory()->create(['name' => 'QA-TEST Retest', 'email' => 'qa-test+2@example.com']))->create();
        OrderItem::factory()->create(['order_id' => $qa->id, 'product_id' => $product->id, 'product_name' => $product->name]);

        $stock = app(StockService::class);
        $stock->decrement($product, 3, $qa);
        $stock->decrement($product, 1, $real);
        $this->assertSame(6, $product->fresh()->stock_quantity);

        NewsletterSubscriber::factory()->create(['email' => 'qa-test+news@example.com']);
        NewsletterSubscriber::factory()->create(['email' => 'someone@example.com']);
        ContactMessage::create(['name' => 'QA-TEST <script>alert(1)</script>', 'email' => 'a@example.com', 'message' => 'x']);

        $this->artisan('shop:purge-qa-data')->assertSuccessful();
        $this->assertModelExists($qa); // dry run changes nothing

        $this->artisan('shop:purge-qa-data', ['--force' => true])->assertSuccessful();

        $this->assertSame(9, $product->fresh()->stock_quantity); // only the test order's 3 units come back
        $this->assertSame(1, StockMovement::where('order_id', $real->id)->count());
        $this->assertSame(0, StockMovement::whereNull('order_id')->where('delta', '<', 0)->count());
        $this->assertModelExists($real);
        $this->assertDatabaseMissing('orders', ['id' => $qa->id]);
        $this->assertDatabaseMissing('order_items', ['order_id' => $qa->id]);
        $this->assertDatabaseMissing('customers', ['email' => 'qa-test+2@example.com']);
        $this->assertDatabaseMissing('products', ['id' => $qaProduct->id]);
        $this->assertSame(['someone@example.com'], NewsletterSubscriber::pluck('email')->all());
        $this->assertSame(0, ContactMessage::count());
    }
}
