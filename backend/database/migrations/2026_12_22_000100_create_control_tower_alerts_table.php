<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The HQ control tower's alerts feed: unaccepted escalations, SLA breaches,
 * low ratings, branch auto-pauses and anomaly alerts, newest first, each one
 * acknowledged once by a manager. `subject_key` names the entity an alert is
 * about (an order, a branch or a driver) so writers can skip duplicates and
 * the anomaly detector can keep its cooldown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('control_tower_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 24);
            $table->string('severity', 10);
            $table->string('subject_key', 40);
            $table->string('title');
            $table->string('body', 500)->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['company_id', 'created_at']);
            $table->index(['branch_id', 'created_at']);
            $table->index(['kind', 'subject_key', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('control_tower_alerts');
    }
};
