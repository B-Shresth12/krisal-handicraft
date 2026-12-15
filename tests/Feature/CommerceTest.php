<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementReason;
use App\Exceptions\InsufficientStockException;
use App\Filament\Pages\Inventory;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\OrderReferenceGenerator;
use App\Services\StockService;
use Database\Seeders\DemoOrdersSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CommerceTest extends TestCase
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

    public function test_order_reference_generator_is_sequential_and_per_year(): void
    {
        $generator = app(OrderReferenceGenerator::class);
        $year = (int) now()->format('Y');

        $this->assertSame('KRISAL-'.$year.'-00001', $generator->next());
        $this->assertSame('KRISAL-'.$year.'-00002', $generator->next());
        $this->assertSame('KRISAL-2024-00001', $generator->next(2024));
        $this->assertSame('KRISAL-2024-00002', $generator->next(2024));
        $this->assertSame('KRISAL-'.$year.'-00003', $generator->next());
    }

    public function test_stock_service_logs_movements_and_never_goes_negative(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 5]);
        $service = app(StockService::class);

        $movement = $service->decrement($product, 2);

        $this->assertSame(3, $product->fresh()->stock_quantity);
        $this->assertSame(-2, $movement->delta);
        $this->assertSame(3, $movement->quantity_after);
        $this->assertSame(StockMovementReason::Manual, $movement->reason);
        $this->assertSame($this->admin->id, $movement->user_id);

        $service->increment($product, 1);
        $this->assertSame(4, $product->fresh()->stock_quantity);

        $service->adjust($product, -1, StockMovementReason::Manual, 'Damaged in transit');
        $this->assertSame(3, $product->fresh()->stock_quantity);
        $this->assertSame('Damaged in transit', StockMovement::latest('id')->first()->note);

        $movementCount = StockMovement::count();

        try {
            $service->decrement($product, 10);
            $this->fail('Decrementing below zero should throw.');
        } catch (InsufficientStockException) {
            // Expected.
        }

        $this->assertSame(3, $product->fresh()->stock_quantity);
        $this->assertSame($movementCount, StockMovement::count());
    }

    public function test_stock_service_uses_order_reasons(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 5]);
        $order = Order::factory()->create();
        $service = app(StockService::class);

        $placed = $service->decrement($product, 2, $order);

        $this->assertSame(StockMovementReason::OrderPlaced, $placed->reason);
        $this->assertSame($order->id, $placed->order_id);
        $this->assertSame(3, $product->fresh()->stock_quantity);

        $cancelled = $service->increment($product, 2, $order);

        $this->assertSame(StockMovementReason::OrderCancelled, $cancelled->reason);
        $this->assertSame($order->id, $cancelled->order_id);
        $this->assertSame(5, $product->fresh()->stock_quantity);
    }

    public function test_manual_inline_stock_edit_creates_a_movement(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 5]);

        Livewire::test(ListProducts::class)
            ->call('updateTableColumnState', 'stock_quantity', (string) $product->id, '8');

        $this->assertSame(8, $product->fresh()->stock_quantity);

        $movement = StockMovement::where('product_id', $product->id)->sole();

        $this->assertSame(3, $movement->delta);
        $this->assertSame(8, $movement->quantity_after);
        $this->assertSame(StockMovementReason::Manual, $movement->reason);
        $this->assertSame($this->admin->id, $movement->user_id);
    }

    public function test_stock_service_does_not_create_duplicate_observer_movements(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 5]);

        app(StockService::class)->decrement($product, 2);

        $this->assertSame(1, StockMovement::where('product_id', $product->id)->count());
    }

    public function test_cancelling_an_order_restocks_exactly_once(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 10]);
        $order = Order::factory()->create(['status' => OrderStatus::Pending]);

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
        ]);

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->callAction('cancelRestock');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(12, $product->fresh()->stock_quantity);

        $movement = StockMovement::where('order_id', $order->id)->sole();

        $this->assertSame(2, $movement->delta);
        $this->assertSame(StockMovementReason::OrderCancelled, $movement->reason);

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->assertActionHidden('cancelRestock');

        $this->assertSame(12, $product->fresh()->stock_quantity);
        $this->assertSame(1, StockMovement::where('order_id', $order->id)->count());
    }

    public function test_order_view_shows_the_full_checkout_address_and_phone(): void
    {
        $order = Order::factory()->create([
            'shipping_address' => [
                'fullName' => 'Asha Gurung',
                'email' => 'asha@example.test',
                'phone' => '9800000001',
                'address' => 'Jhamsikhel Road 12',
                'city' => 'Lalitpur',
                'province' => 'Bagmati Province',
                'postalCode' => '44600',
                'country' => 'Nepal',
            ],
        ]);

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->assertSee('Asha Gurung')
            ->assertSee('Jhamsikhel Road 12')
            ->assertSee('Lalitpur, Bagmati Province, 44600')
            ->assertSee('9800000001');
    }

    public function test_staff_can_set_any_status_and_stock_follows_cancellation(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 10]);
        $order = Order::factory()->create(['status' => OrderStatus::Pending]);
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 2]);

        // [new status, expected stock]: straight to delivered, back to pending, cancel (twice), reopen.
        foreach ([['delivered', 10], ['pending', 10], ['cancelled', 12], ['cancelled', 12], ['shipped', 10]] as [$status, $stock]) {
            Livewire::test(ViewOrder::class, ['record' => $order->id])
                ->callAction('changeStatus', ['status' => $status])
                ->assertHasNoActionErrors();

            $this->assertSame($status, $order->fresh()->status->value);
            $this->assertSame($stock, $product->fresh()->stock_quantity);
        }
    }

    public function test_reopening_a_cancelled_order_is_refused_without_stock(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 0]);
        $order = Order::factory()->create(['status' => OrderStatus::Pending]);
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 2]);

        Livewire::test(ViewOrder::class, ['record' => $order->id])->callAction('cancelRestock');
        $product->refresh()->update(['stock_quantity' => 1]);

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->callAction('changeStatus', ['status' => 'pending'])
            ->assertNotified('The order cannot be reopened');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(1, $product->fresh()->stock_quantity);
    }

    public function test_marking_payment_paid_updates_the_order_and_creates_a_payment(): void
    {
        $order = Order::factory()->create([
            'payment_status' => PaymentStatus::Pending,
            'total_usd' => 100,
            'total_npr' => 13500,
        ]);

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->callAction('markPaid');

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);

        $payment = Payment::where('order_id', $order->id)->sole();

        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame('100.00', $payment->amount_usd);
        $this->assertNotNull($payment->paid_at);
    }

    public function test_inventory_adjust_action_updates_stock_and_respects_zero(): void
    {
        $product = Product::factory()->create(['stock_quantity' => 5]);

        Livewire::test(Inventory::class)
            ->callTableAction('adjustStock', $product, [
                'mode' => 'add',
                'quantity' => 3,
                'note' => 'Delivery from workshop',
            ]);

        $this->assertSame(8, $product->fresh()->stock_quantity);
        $this->assertSame(1, StockMovement::where('product_id', $product->id)->count());

        Livewire::test(Inventory::class)
            ->callTableAction('adjustStock', $product, [
                'mode' => 'remove',
                'quantity' => 20,
            ]);

        $this->assertSame(8, $product->fresh()->stock_quantity);
        $this->assertSame(1, StockMovement::where('product_id', $product->id)->count());

        Livewire::test(Inventory::class)
            ->callTableAction('adjustStock', $product, [
                'mode' => 'set',
                'quantity' => 2,
            ]);

        $this->assertSame(2, $product->fresh()->stock_quantity);
        $this->assertSame(-6, StockMovement::latest('id')->first()->delta);
    }

    public function test_inventory_adjusts_the_chosen_size_of_a_product_with_sizes(): void
    {
        $product = Product::factory()->create();
        $product->sizes()->createMany([
            ['label' => 'Small', 'price' => 10, 'price_npr' => 1350, 'stock_quantity' => 4, 'sort_order' => 1],
            ['label' => 'Large', 'price' => 20, 'price_npr' => 2700, 'stock_quantity' => 1, 'sort_order' => 2],
        ]);
        $large = $product->sizes()->where('label', 'Large')->sole();

        Livewire::test(Inventory::class)
            ->callTableAction('adjustStock', $product, ['size_id' => $large->id, 'mode' => 'set', 'quantity' => 6])
            ->assertHasNoTableActionErrors();

        $this->assertSame(6, $large->fresh()->stock_quantity);
        $this->assertSame(10, $product->fresh()->stock_quantity);
        $this->assertSame([$large->id, 5, 6], [
            StockMovement::latest('id')->first()->product_size_id,
            StockMovement::latest('id')->first()->delta,
            StockMovement::latest('id')->first()->quantity_after,
        ]);

        Livewire::test(Inventory::class)
            ->callTableAction('adjustStock', $product, ['mode' => 'add', 'quantity' => 1])
            ->assertHasTableActionErrors(['size_id']);
    }

    public function test_customer_lifetime_spend_excludes_cancelled_orders(): void
    {
        $customer = Customer::factory()->create();

        Order::factory()->create(['customer_id' => $customer->id, 'total_usd' => 100]);
        Order::factory()->create(['customer_id' => $customer->id, 'total_usd' => 50]);
        Order::factory()->cancelled()->create(['customer_id' => $customer->id, 'total_usd' => 40]);

        $this->assertSame(150.0, $customer->lifetime_spend_usd);
        $this->assertSame('150', (string) $customer->orders()->where('status', '!=', 'cancelled')->sum('total_usd'));
    }

    public function test_order_and_customer_pages_load_without_lazy_loading(): void
    {
        $order = Order::factory()->create();
        OrderItem::factory()->create(['order_id' => $order->id]);
        Payment::factory()->create(['order_id' => $order->id]);

        $this->get('/admin/orders')->assertOk();
        $this->get('/admin/orders/'.$order->id)->assertOk();
        $this->get('/admin/customers')->assertOk();
        $this->get('/admin/customers/'.$order->customer_id)->assertOk();
        $this->get('/admin/inventory')->assertOk();
    }

    public function test_demo_orders_seeder_is_local_only(): void
    {
        $this->seed(DemoOrdersSeeder::class);

        $this->assertSame(0, Customer::count());
        $this->assertSame(0, Order::count());
    }

    public function test_order_factory_references_are_unique(): void
    {
        $references = Order::factory()->count(3)->create()->pluck('reference');

        $this->assertCount(3, $references->unique());
    }
}
