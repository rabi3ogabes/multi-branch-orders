<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An order won by a campaign message: at most one message per order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_message_id')->constrained()->cascadeOnDelete();
            $table->string('via', 16); // coupon | open
            $table->string('status', 16)->default('pending'); // pending | delivered | cancelled
            $table->unsignedInteger('revenue_minor')->default(0); // order total once delivered
            $table->timestamp('attributed_at');
            $table->timestamps();

            $table->index(['campaign_message_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_conversions');
    }
};
