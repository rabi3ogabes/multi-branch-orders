<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each automatic trigger already did for a customer and occasion (its
 * dedupe key), so the scans that run every few minutes skip settled cases
 * instead of asking the sender again. Quiet-hours deferrals are retried.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_trigger_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 32);
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('dedupe_key', 120);
            $table->string('outcome', 20);
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('attempted_at');

            $table->unique(['trigger', 'customer_id', 'dedupe_key']);
            $table->index(['trigger', 'branch_id', 'attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_trigger_attempts');
    }
};
