<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stamp cards: "order 5 times from Burger House, the 6th side is on us".
 * Each delivered order that qualifies leaves one stamp per card (never two
 * for one order). A full card turns into a personal single-use voucher and
 * a fresh card starts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_stamp_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name_en', 80);
            $table->string('name_ar', 80);
            $table->string('description_en', 200)->nullable();
            $table->string('description_ar', 200)->nullable();
            $table->unsignedTinyInteger('stamps_required');
            $table->unsignedInteger('min_subtotal')->default(0);
            $table->string('kind', 20);
            $table->unsignedInteger('value')->default(0);
            $table->unsignedInteger('max_discount')->nullable();
            $table->unsignedSmallInteger('valid_days')->default(30);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'is_active', 'sort']);
        });

        Schema::create('loyalty_stamps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stamp_card_id')->constrained('loyalty_stamp_cards')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['stamp_card_id', 'order_id']);
            $table->index(['stamp_card_id', 'customer_id']);
        });

        Schema::create('loyalty_stamp_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stamp_card_id')->constrained('loyalty_stamp_cards')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['stamp_card_id', 'customer_id']);
            $table->index(['customer_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_stamp_rewards');
        Schema::dropIfExists('loyalty_stamps');
        Schema::dropIfExists('loyalty_stamp_cards');
    }
};
