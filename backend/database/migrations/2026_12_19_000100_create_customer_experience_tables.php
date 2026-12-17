<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 5, the customer web app: public tracking links, ratings and the
 * loyalty ledger.
 *
 * - orders.tracking_token: the secret in the shareable tracking link
 *   (/t/{code}?k={token}). Existing orders get one here.
 * - orders.points_redeemed / points_discount: loyalty points spent on the
 *   order; the discount is part of orders.discount.
 * - ratings: one per order, food and (for driver deliveries) delivery stars.
 * - loyalty_ledger: every points movement; customers.points stays the
 *   cached balance, updated in the same transaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('tracking_token', 32)->nullable()->unique()->after('code');
            $table->unsignedInteger('points_redeemed')->default(0)->after('discount');
            $table->unsignedInteger('points_discount')->default(0)->after('points_redeemed');
        });

        DB::table('orders')->whereNull('tracking_token')->select('id')->chunkById(500, function ($orders): void {
            foreach ($orders as $order) {
                DB::table('orders')->where('id', $order->id)->update(['tracking_token' => Str::random(32)]);
            }
        });

        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->unsignedTinyInteger('food_stars');
            $table->unsignedTinyInteger('delivery_stars')->nullable();
            $table->json('tags')->nullable();
            $table->string('comment', 500)->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'id']);
            $table->index(['branch_id', 'created_at']);
        });

        Schema::create('loyalty_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            // earn | redeem | referral_bonus | welcome_bonus | reversal | adjustment
            $table->string('type', 16);
            $table->integer('points');
            $table->integer('balance_after');
            $table->string('note')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['customer_id', 'id']);
            $table->index(['order_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_ledger');
        Schema::dropIfExists('ratings');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['tracking_token']);
            $table->dropColumn(['tracking_token', 'points_redeemed', 'points_discount']);
        });
    }
};
