<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Storefront reviews belong to a customer (one per product), and a
     * payment records why it failed (e.g. "order cancelled").
     */
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
            $table->unique(['customer_id', 'product_id']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('failure_reason')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('failure_reason');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'product_id']);
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
