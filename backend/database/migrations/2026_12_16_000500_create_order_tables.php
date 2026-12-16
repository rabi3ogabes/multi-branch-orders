<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers, addresses, orders and their audit trail, plus the coupons that
 * checkout discounts and apology vouchers use.
 *
 * Orders snapshot everything a later menu edit could change (names, prices,
 * options, the delivery address), so an order always reads as it was placed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Self-throttling: remember when the system (not a manager) set busy/paused,
        // so it only ever undoes its own changes.
        Schema::table('branches', function (Blueprint $table) {
            $table->boolean('auto_throttled')->default(false)->after('max_parallel_orders');
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->date('birthday')->nullable();
            $table->boolean('wa_opt_in')->default(false);
            $table->boolean('push_opt_in')->default(true);
            $table->string('referral_code', 12)->unique();
            $table->foreignId('referred_by')->nullable()->constrained('customers')->nullOnDelete();
            $table->unsignedInteger('points')->default(0);
            $table->string('tier', 12)->default('bronze');
            $table->unsignedInteger('orders_count')->default(0);
            $table->timestamp('last_order_at')->nullable();
            $table->timestamps();
        });

        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40);
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('street')->nullable();
            $table->string('building', 60)->nullable();
            $table->string('floor', 20)->nullable();
            $table->string('apartment', 20)->nullable();
            $table->string('directions', 500)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->cascadeOnDelete();
            // Personal vouchers (apology, birthday, referral) belong to one customer.
            $table->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->string('type', 10); // percent | fixed
            $table->unsignedInteger('value'); // percent points, or minor units
            $table->unsignedInteger('max_discount')->nullable();
            $table->unsignedInteger('min_subtotal')->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_customer')->default(1);
            $table->unsignedInteger('uses')->default(0);
            $table->string('reason', 30)->default('campaign');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('brand_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('original_branch_id')->constrained('branches');
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('address_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 10)->default('app');
            $table->string('type', 10);
            $table->string('status', 24);

            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('delivery_fee')->default(0);
            $table->unsignedInteger('discount')->default(0);
            $table->unsignedInteger('total');
            $table->string('currency', 3);
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();

            $table->string('payment_method', 10);
            $table->string('payment_status', 12);
            $table->string('payment_reference')->nullable();

            // Delivery snapshot.
            $table->decimal('delivery_lat', 10, 7)->nullable();
            $table->decimal('delivery_lng', 10, 7)->nullable();
            $table->json('delivery_address')->nullable();
            $table->decimal('distance_km', 6, 2)->nullable();
            $table->string('delivery_otp', 4)->nullable();

            // Timing.
            $table->unsignedSmallInteger('predicted_prep_min');
            $table->unsignedSmallInteger('actual_prep_min')->nullable();
            $table->unsignedSmallInteger('quoted_eta_min');
            $table->timestamp('pending_since')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('ready_actual_at')->nullable();
            $table->timestamp('promised_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            // Acceptance escalation.
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->unsignedTinyInteger('reroute_count')->default(0);

            $table->string('notes', 500)->nullable();
            $table->string('cancel_reason', 40)->nullable();
            $table->string('idempotency_key', 80);
            $table->string('request_hash', 64);
            $table->timestamps();

            $table->unique(['customer_id', 'idempotency_key']);
            $table->index(['branch_id', 'status']);
            $table->index(['status', 'pending_since']);
            $table->index(['customer_id', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name_en');
            $table->string('name_ar');
            $table->unsignedInteger('unit_price'); // base or branch price, before options
            $table->integer('options_total')->default(0); // per unit
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('line_total');
            $table->unsignedSmallInteger('prep_minutes');
            $table->string('notes', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('order_item_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_id')->nullable()->constrained()->nullOnDelete();
            $table->string('group_name_en');
            $table->string('group_name_ar');
            $table->string('name_en');
            $table->string('name_ar');
            $table->integer('price_delta');
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24)->default('status');
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('actor_type', 10);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'id']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('order_item_options');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('customers');
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('auto_throttled'));
    }
};
