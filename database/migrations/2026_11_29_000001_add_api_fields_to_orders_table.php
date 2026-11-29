<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Storefront API support: an optional idempotency key so a retried
     * checkout cannot create a second order, and a snapshot of the shipping
     * method so an old receipt keeps the price it was charged.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('idempotency_key', 100)->nullable()->after('reference');
            $table->json('shipping_method_snapshot')->nullable()->after('shipping_method_name');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unique('idempotency_key');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['idempotency_key', 'shipping_method_snapshot']);
        });
    }
};
