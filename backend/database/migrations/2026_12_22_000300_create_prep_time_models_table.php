<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prep-time model v2: one row per nightly training run per branch, kept as
 * history. At most one row per branch is active (enforced by the trainer,
 * in a transaction); without one the branch predicts with v1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prep_time_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 16);
            $table->boolean('active')->default(false);
            $table->json('features');
            $table->json('coefficients')->nullable();
            $table->double('intercept')->nullable();
            $table->double('lambda');
            $table->unsignedInteger('samples');
            $table->unsignedInteger('outliers')->default(0);
            $table->unsignedInteger('train_samples')->default(0);
            $table->unsignedInteger('holdout_samples')->default(0);
            $table->double('mae_v1')->nullable();
            $table->double('mae_v2')->nullable();
            $table->timestamp('window_from');
            $table->timestamp('window_to');
            $table->timestamp('trained_at');
            $table->timestamps();

            $table->unique(['branch_id', 'version']);
            $table->index(['branch_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prep_time_models');
    }
};
