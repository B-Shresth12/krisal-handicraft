<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NPR prices are now entered by the admin instead of converted from USD.
 * Every blank NPR amount is filled once at the last configured rate, so no
 * product or coupon shows Rs 0, then the rate setting is dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rate = (float) (DB::table('store_settings')->value('usd_to_npr_rate') ?: 135);

        DB::table('products')->whereNull('price_npr')->update([
            'price_npr' => DB::raw('ROUND(price * '.$rate.')'),
        ]);
        DB::table('products')->whereNull('compare_at_price_npr')->whereNotNull('compare_at_price')->update([
            'compare_at_price_npr' => DB::raw('ROUND(compare_at_price * '.$rate.')'),
        ]);
        DB::table('coupons')->whereNull('value_npr')->where('type', 'fixed')->update([
            'value_npr' => DB::raw('ROUND(value * '.$rate.')'),
        ]);
        DB::table('coupons')->whereNull('min_subtotal_npr')->whereNotNull('min_subtotal')->update([
            'min_subtotal_npr' => DB::raw('ROUND(min_subtotal * '.$rate.')'),
        ]);

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price_npr', 12, 2)->nullable(false)->change();
        });

        Schema::table('store_settings', function (Blueprint $table) {
            $table->dropColumn('usd_to_npr_rate');
        });
    }

    public function down(): void
    {
        Schema::table('store_settings', function (Blueprint $table) {
            $table->decimal('usd_to_npr_rate', 10, 4)->default(135);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('price_npr', 12, 2)->nullable()->change();
        });
    }
};
