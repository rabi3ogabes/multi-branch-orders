<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every marketing message that left (or tried to leave) the platform, with
 * its tracking token. The unique keys are the dedupe guarantee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('broadcast_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('trigger', 32);
            $table->string('variant', 32)->nullable();
            $table->string('dedupe_key', 120);
            $table->string('token', 32)->unique();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('outcome', 16); // sent | unreachable
            $table->string('channel', 16)->nullable(); // push | whatsapp | email that got through
            $table->unsignedInteger('cost_minor')->default(0);
            $table->string('link', 255)->nullable();
            $table->json('meta')->nullable(); // notification_logs ids, vars
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'customer_id', 'dedupe_key']);
            $table->unique(['broadcast_id', 'customer_id', 'dedupe_key']);
            $table->index(['customer_id', 'sent_at']);
            $table->index(['customer_id', 'opened_at']);
            $table->index(['company_id', 'trigger', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_messages');
    }
};
