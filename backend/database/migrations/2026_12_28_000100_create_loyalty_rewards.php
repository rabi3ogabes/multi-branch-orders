<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rewards wallet: HQ lists rewards (QAR off, a percent off, free
 * delivery, a free dish) with a points price. A customer swaps points for
 * one and gets a personal single-use code, which checkout applies like any
 * voucher. Each swap is a claim: the points it cost, the code it made.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->string('name_en', 80);
            $table->string('name_ar', 80);
            $table->string('description_en', 200)->nullable();
            $table->string('description_ar', 200)->nullable();
            $table->unsignedInteger('points');
            $table->unsignedInteger('value')->default(0);
            $table->unsignedInteger('max_discount')->nullable();
            $table->unsignedInteger('min_subtotal')->default(0);
            $table->unsignedSmallInteger('valid_days')->default(30);
            $table->unsignedInteger('stock')->nullable();
            $table->unsignedSmallInteger('per_customer')->nullable();
            $table->unsignedInteger('claimed')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'is_active', 'sort']);
        });

        Schema::create('loyalty_reward_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reward_id')->constrained('loyalty_rewards')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('points');
            $table->timestamp('created_at')->nullable();

            $table->index(['customer_id', 'id']);
            $table->index(['reward_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_reward_claims');
        Schema::dropIfExists('loyalty_rewards');
    }
};
