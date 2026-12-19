<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Badges: milestones a customer unlocks by ordering ("First bite", "Tried
 * three kitchens", "Night owl"). Each has a rule, a threshold, an icon and
 * optional bonus points. A badge is earned once and kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rule', 30);
            $table->unsignedInteger('threshold');
            $table->string('name_en', 60);
            $table->string('name_ar', 60);
            $table->string('description_en', 160)->nullable();
            $table->string('description_ar', 160)->nullable();
            $table->string('icon', 40);
            $table->unsignedInteger('bonus_points')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'is_active', 'sort']);
        });

        Schema::create('loyalty_customer_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('badge_id')->constrained('loyalty_badges')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('earned_at');

            $table->unique(['badge_id', 'customer_id']);
            $table->index(['customer_id', 'earned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_customer_badges');
        Schema::dropIfExists('loyalty_badges');
    }
};
