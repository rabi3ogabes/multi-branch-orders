<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every notification the platform sends or decides not to send, one row per channel,
 * with its cost in integer minor units. Provider webhooks update status and cost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 60);
            $table->string('channel', 12);
            $table->string('category', 16)->nullable();
            $table->string('status', 12);
            $table->string('recipient', 120)->nullable();
            $table->string('template', 80)->nullable();
            $table->string('provider_message_id', 128)->nullable()->unique();
            $table->integer('cost_minor')->default(0);
            $table->string('currency', 3)->nullable();
            $table->string('reason', 255)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['order_id', 'event']);
            $table->index(['channel', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
