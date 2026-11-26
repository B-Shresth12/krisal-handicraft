<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Services\CurrencyConverter;
use App\Services\OrderReferenceGenerator;
use Illuminate\Database\Seeder;

/**
 * Local-only demo data. Never called by DatabaseSeeder.
 */
class DemoOrdersSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $products = Product::query()->where('is_active', true)->get();

        if ($products->isEmpty()) {
            $this->command?->warn('DemoOrdersSeeder skipped: seed products first.');

            return;
        }

        if (Order::query()->where('notes', 'Demo order')->exists()) {
            $this->command?->info('Demo orders already exist, skipping.');

            return;
        }

        $customers = Customer::factory()->count(10)->create();
        $rate = app(CurrencyConverter::class)->rate();
        $generator = app(OrderReferenceGenerator::class);

        $statuses = [
            OrderStatus::Pending,
            OrderStatus::Pending,
            OrderStatus::Processing,
            OrderStatus::Processing,
            OrderStatus::Shipped,
            OrderStatus::Delivered,
            OrderStatus::Delivered,
            OrderStatus::Cancelled,
        ];

        for ($index = 0; $index < 25; $index++) {
            $status = fake()->randomElement($statuses);
            $placedAt = now()->subDays(fake()->numberBetween(0, 60))->subMinutes(fake()->numberBetween(0, 1440));
            $provider = fake()->randomElement(PaymentProvider::cases());

            $paymentStatus = match ($status) {
                OrderStatus::Cancelled => fake()->boolean(50) ? PaymentStatus::Refunded : PaymentStatus::Pending,
                OrderStatus::Pending => PaymentStatus::Pending,
                default => PaymentStatus::Paid,
            };

            $order = Order::create([
                'reference' => $generator->next((int) $placedAt->format('Y')),
                'customer_id' => $customers->random()->id,
                'shipping_method_name' => fake()->randomElement(['Standard Worldwide Courier', 'DHL Express Priority Air']),
                'status' => $status,
                'payment_status' => $paymentStatus,
                'payment_provider' => $provider,
                'display_currency' => Currency::Usd,
                'exchange_rate' => $rate,
                'subtotal_usd' => 0,
                'subtotal_npr' => 0,
                'discount_usd' => 0,
                'discount_npr' => 0,
                'shipping_usd' => 0,
                'shipping_npr' => 0,
                'tax_usd' => 0,
                'tax_npr' => 0,
                'total_usd' => 0,
                'total_npr' => 0,
                'shipping_address' => [
                    'name' => fake()->name(),
                    'line1' => fake()->streetAddress(),
                    'city' => fake()->city(),
                    'postcode' => fake()->postcode(),
                    'country' => 'NP',
                ],
                'billing_address' => null,
                'shipping_country' => 'NP',
                'notes' => 'Demo order',
                'placed_at' => $placedAt,
                'ip_address' => null,
            ]);

            $subtotalUsd = 0.0;
            $subtotalNpr = 0.0;

            foreach ($products->random(fake()->numberBetween(1, 3)) as $product) {
                $quantity = fake()->numberBetween(1, 2);
                $unitUsd = (float) $product->price;
                $unitNpr = (int) $product->effective_price_npr;
                $lineUsd = round($unitUsd * $quantity, 2);
                $lineNpr = $unitNpr * $quantity;

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_public_id' => $product->public_id,
                    'product_name' => $product->name,
                    'quantity' => $quantity,
                    'unit_price_usd' => $unitUsd,
                    'unit_price_npr' => $unitNpr,
                    'line_total_usd' => $lineUsd,
                    'line_total_npr' => $lineNpr,
                ]);

                $subtotalUsd += $lineUsd;
                $subtotalNpr += $lineNpr;
            }

            $shippingUsd = fake()->randomElement([0, 15, 35]);
            $shippingNpr = (int) round($shippingUsd * $rate);
            $totalUsd = round($subtotalUsd + $shippingUsd, 2);
            $totalNpr = $subtotalNpr + $shippingNpr;

            $order->update([
                'subtotal_usd' => $subtotalUsd,
                'subtotal_npr' => $subtotalNpr,
                'shipping_usd' => $shippingUsd,
                'shipping_npr' => $shippingNpr,
                'total_usd' => $totalUsd,
                'total_npr' => $totalNpr,
            ]);

            if ($paymentStatus !== PaymentStatus::Pending) {
                Payment::create([
                    'order_id' => $order->id,
                    'provider' => $provider,
                    'status' => $paymentStatus,
                    'amount_usd' => $totalUsd,
                    'amount_npr' => $totalNpr,
                    'paid_at' => $paymentStatus === PaymentStatus::Paid ? $placedAt->copy()->addHour() : null,
                ]);
            }
        }
    }
}
