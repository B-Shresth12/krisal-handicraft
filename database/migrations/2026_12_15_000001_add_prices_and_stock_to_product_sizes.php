<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sizes become the sellable variants: each has its own USD price, NPR price
 * and stock. Existing sizes take their product's prices, and the product's
 * stock moves to its first size, so the product's derived totals (lowest
 * price, summed stock) are unchanged. Order items and stock movements record
 * the size so cancellations restock the right one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_sizes', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable()->after('label');
            $table->decimal('price_npr', 12, 2)->nullable()->after('price');
            $table->unsignedInteger('stock_quantity')->default(0)->after('price_npr');
        });

        DB::table('product_sizes')->update([
            'price' => DB::raw('(select price from products where products.id = product_sizes.product_id)'),
            'price_npr' => DB::raw('(select price_npr from products where products.id = product_sizes.product_id)'),
        ]);

        $firstSizes = DB::table('product_sizes')
            ->orderBy('product_id')->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'product_id'])
            ->unique('product_id');

        foreach ($firstSizes as $size) {
            DB::table('product_sizes')->where('id', $size->id)->update([
                'stock_quantity' => DB::table('products')->where('id', $size->product_id)->value('stock_quantity'),
            ]);
        }

        Schema::table('product_sizes', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable(false)->change();
            $table->decimal('price_npr', 12, 2)->nullable(false)->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('product_size_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
        });

        DB::table('order_items')->whereNotNull('size_label')->whereNotNull('product_id')->update([
            'product_size_id' => DB::raw('(select ps.id from product_sizes ps where ps.product_id = order_items.product_id and lower(ps.label) = lower(order_items.size_label) limit 1)'),
        ]);

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('product_size_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_size_id');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_size_id');
        });

        Schema::table('product_sizes', function (Blueprint $table) {
            $table->dropColumn(['price', 'price_npr', 'stock_quantity']);
        });
    }
};
