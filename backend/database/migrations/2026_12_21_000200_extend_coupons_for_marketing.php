<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 coupons: free delivery and BOGO types, branch scope, product and
 * category scope, first-order-only codes. Orders remember when a tier's
 * free-delivery perk paid their delivery fee (the monthly allowance counts
 * those).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->string('type', 20)->change(); // percent | fixed | free_delivery | bogo
            $table->foreignId('branch_id')->nullable()->after('brand_id')->constrained()->cascadeOnDelete();
            $table->boolean('first_order_only')->default(false)->after('max_uses_per_customer');
            $table->json('product_ids')->nullable()->after('first_order_only');
            $table->json('category_ids')->nullable()->after('product_ids');

            $table->index(['customer_id', 'expires_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('free_delivery_perk')->default(false)->after('points_discount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('free_delivery_perk'));

        Schema::table('coupons', function (Blueprint $table) {
            $table->dropIndex(['customer_id', 'expires_at']);
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['first_order_only', 'product_ids', 'category_ids']);
        });
    }
};
