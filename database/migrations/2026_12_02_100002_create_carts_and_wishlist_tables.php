<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server-side carts and wishlists for guests (X-Guest-Token) and
     * customers. Prices are never stored here; they are always quoted live.
     */
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->nullable()->unique();
            $table->foreignId('customer_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('coupon_code')->nullable();
            $table->string('delivery_method')->default('standard');
            $table->string('country')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
            $table->index('last_activity_at');
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('color', 150)->default('');
            $table->string('size', 150)->default('');
            $table->unsignedSmallInteger('quantity');
            $table->timestamps();
            $table->unique(['cart_id', 'product_id', 'color', 'size']);
        });

        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('guest_token')->nullable()->index();
            $table->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['customer_id', 'product_id']);
            $table->unique(['guest_token', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlist_items');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
    }
};
