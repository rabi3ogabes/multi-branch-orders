<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nightly RFM snapshot per customer and company (marketing:segments), from
 * delivered orders. Segment queries and broadcasts read from here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('orders_total')->default(0);
            $table->timestamp('first_order_at')->nullable();
            $table->timestamp('last_order_at')->nullable();
            $table->unsignedInteger('recency_days')->default(0);
            $table->unsignedInteger('frequency_90d')->default(0);
            $table->unsignedBigInteger('monetary_90d_minor')->default(0);
            $table->unsignedTinyInteger('r_score')->default(1);
            $table->unsignedTinyInteger('f_score')->default(1);
            $table->unsignedTinyInteger('m_score')->default(1);
            $table->string('rfm_segment', 16); // new | active | at_risk | lost | vip
            $table->json('brand_ids')->nullable();
            $table->unsignedSmallInteger('brand_count')->default(0);
            $table->json('orders_by_brand')->nullable(); // {brand_id: count}
            $table->foreignId('favorite_brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->foreignId('favorite_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('home_branch_id')->nullable()->constrained('branches')->nullOnDelete(); // the delivery area they order from most
            $table->timestamp('computed_at');
            $table->timestamps();

            $table->unique(['customer_id', 'company_id']);
            $table->index(['company_id', 'rfm_segment']);
            $table->index(['company_id', 'home_branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_stats');
    }
};
