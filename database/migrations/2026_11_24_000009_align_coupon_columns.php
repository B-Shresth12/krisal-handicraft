<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The coupon columns were renamed to match the shared domain vocabulary
     * (subtotal, max uses). Fresh databases run this after the create
     * migration, so the renames are guarded by column checks.
     */
    public function up(): void
    {
        if (Schema::hasColumn('coupons', 'min_order_total')) {
            Schema::table('coupons', function (Blueprint $table) {
                $table->renameColumn('min_order_total', 'min_subtotal');
            });
        }

        if (Schema::hasColumn('coupons', 'min_order_total_npr')) {
            Schema::table('coupons', function (Blueprint $table) {
                $table->renameColumn('min_order_total_npr', 'min_subtotal_npr');
            });
        }

        if (Schema::hasColumn('coupons', 'usage_limit')) {
            Schema::table('coupons', function (Blueprint $table) {
                $table->renameColumn('usage_limit', 'max_uses');
            });
        }

        if (! Schema::hasColumn('coupons', 'max_uses_per_email')) {
            Schema::table('coupons', function (Blueprint $table) {
                $table->unsignedInteger('max_uses_per_email')->nullable()->after('max_uses');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('coupons', 'max_uses_per_email')) {
            Schema::table('coupons', function (Blueprint $table) {
                $table->dropColumn('max_uses_per_email');
            });
        }

        if (Schema::hasColumn('coupons', 'min_subtotal')) {
            Schema::table('coupons', function (Blueprint $table) {
                $table->renameColumn('min_subtotal', 'min_order_total');
            });
        }

        if (Schema::hasColumn('coupons', 'min_subtotal_npr')) {
            Schema::table('coupons', function (Blueprint $table) {
                $table->renameColumn('min_subtotal_npr', 'min_order_total_npr');
            });
        }

        if (Schema::hasColumn('coupons', 'max_uses')) {
            Schema::table('coupons', function (Blueprint $table) {
                $table->renameColumn('max_uses', 'usage_limit');
            });
        }
    }
};
