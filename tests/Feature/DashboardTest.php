<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Widgets\BestSellingProducts;
use App\Filament\Widgets\RecentOrders;
use App\Filament\Widgets\RevenueChart;
use App\Filament\Widgets\StoreStatsOverview;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->admin);
    }

    public function test_dashboard_and_list_pages_load_with_data(): void
    {
        $product = Product::factory()->create();
        $order = Order::factory()->create(['placed_at' => now()]);

        OrderItem::factory()->for($order)->create([
            'product_id' => $product->id,
            'quantity' => 3,
        ]);

        $this->get('/admin')->assertOk();
        $this->get('/admin/orders')->assertOk();
        $this->get("/admin/orders/{$order->getRouteKey()}")->assertOk();
        $this->get('/admin/customers')->assertOk();
        $this->get('/admin/products')->assertOk();
        $this->get('/admin/inventory')->assertOk();
    }

    public function test_stats_overview_renders_the_five_required_stats(): void
    {
        $customer = Customer::factory()->create();
        Order::factory()->for($customer)->create([
            'status' => OrderStatus::Processing,
            'total_usd' => 120,
            'total_npr' => 16200,
            'placed_at' => now(),
        ]);

        Livewire::test(StoreStatsOverview::class)
            ->assertSee('Revenue')
            ->assertSee('Total orders')
            ->assertSee('Pending orders')
            ->assertSee('Low stock')
            ->assertSee('New customers');
    }

    public function test_revenue_chart_toggles_currency_and_excludes_cancelled_orders(): void
    {
        Order::factory()->create([
            'total_usd' => 100,
            'total_npr' => 13500,
            'placed_at' => now(),
        ]);

        Order::factory()->cancelled()->create([
            'total_usd' => 999,
            'total_npr' => 134865,
            'placed_at' => now(),
        ]);

        $widget = new RevenueChart;
        $method = new ReflectionMethod($widget, 'getData');
        $method->setAccessible(true);

        $usd = $method->invoke($widget);
        $this->assertCount(30, $usd['labels']);
        $this->assertEqualsWithDelta(100.0, (float) end($usd['datasets'][0]['data']), 0.001);

        $widget->filter = 'npr';
        $npr = $method->invoke($widget);
        $this->assertEqualsWithDelta(13500.0, (float) end($npr['datasets'][0]['data']), 0.001);
    }

    public function test_best_selling_products_exclude_cancelled_orders(): void
    {
        $best = Product::factory()->create(['name' => 'Best Seller']);
        $cancelled = Product::factory()->create(['name' => 'Cancelled Only']);

        $order = Order::factory()->create();
        OrderItem::factory()->for($order)->create([
            'product_id' => $best->id,
            'quantity' => 5,
        ]);

        $cancelledOrder = Order::factory()->cancelled()->create();
        OrderItem::factory()->for($cancelledOrder)->create([
            'product_id' => $cancelled->id,
            'quantity' => 20,
        ]);

        Livewire::test(BestSellingProducts::class)
            ->loadTable()
            ->assertCanSeeTableRecords([$best])
            ->assertCanNotSeeTableRecords([$cancelled]);
    }

    public function test_recent_orders_widget_lists_the_latest_orders(): void
    {
        $oldest = Order::factory()->create(['placed_at' => now()->subDays(10)]);

        $latest = collect(range(1, 5))->map(
            fn (int $offset): Order => Order::factory()->create([
                'placed_at' => now()->subMinutes($offset),
            ]),
        );

        Livewire::test(RecentOrders::class)
            ->loadTable()
            ->assertCanSeeTableRecords($latest)
            ->assertCanNotSeeTableRecords([$oldest]);
    }
}
