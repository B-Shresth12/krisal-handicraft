<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code')->nullable();
            $table->foreignId('shipping_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('shipping_method_name')->nullable();
            $table->string('status')->default('pending');
            $table->string('payment_status')->default('pending');
            $table->string('payment_provider')->default('cod');
            $table->string('display_currency', 3)->default('USD');
            $table->decimal('exchange_rate', 10, 4)->default(1);
            $table->decimal('subtotal_usd', 12, 2)->default(0);
            $table->decimal('subtotal_npr', 12, 2)->default(0);
            $table->decimal('discount_usd', 12, 2)->default(0);
            $table->decimal('discount_npr', 12, 2)->default(0);
            $table->decimal('shipping_usd', 12, 2)->default(0);
            $table->decimal('shipping_npr', 12, 2)->default(0);
            $table->decimal('tax_usd', 12, 2)->default(0);
            $table->decimal('tax_npr', 12, 2)->default(0);
            $table->decimal('total_usd', 12, 2)->default(0);
            $table->decimal('total_npr', 12, 2)->default(0);
            $table->json('shipping_address');
            $table->json('billing_address')->nullable();
            $table->string('shipping_country', 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('placed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('shipping_country');
            $table->index(['status', 'placed_at']);
            $table->index(['payment_status', 'placed_at']);
            $table->index('placed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
