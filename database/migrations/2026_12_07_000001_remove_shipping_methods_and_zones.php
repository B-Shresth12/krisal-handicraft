<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shipping zones/methods and delivery-method selection were removed (KH-03).
 * Orders keep shipping_method_name, shipping_method_snapshot and the stored
 * shipping amounts as history. down() restores the structure, not the rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_method_id');
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->dropColumn(['delivery_method', 'country']);
        });

        Schema::dropIfExists('shipping_methods');
        Schema::dropIfExists('shipping_zones');
    }

    public function down(): void
    {
        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_worldwide')->default(false);
            $table->json('countries')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['sort_order', 'is_active']);
        });

        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_zone_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('delivery_time')->nullable();
            $table->decimal('price', 10, 2);
            $table->decimal('price_npr', 12, 2)->nullable();
            $table->decimal('free_threshold', 10, 2)->nullable();
            $table->decimal('free_threshold_npr', 12, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['shipping_zone_id', 'code']);
            $table->index(['sort_order', 'is_active']);
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->string('delivery_method')->default('standard')->after('coupon_code');
            $table->string('country')->nullable()->after('delivery_method');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('shipping_method_id')->nullable()->after('coupon_code')->constrained()->nullOnDelete();
        });
    }
};
