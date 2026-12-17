<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which model predicted the prep time stored on accept: "v1", "v2.<version>"
 * or "kitchen" (the branch typed its own estimate). Null before acceptance
 * and for orders accepted before Phase 8.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('prep_model', 16)->nullable()->after('actual_prep_min');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('prep_model');
        });
    }
};
