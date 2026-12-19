<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drive-thru live location: a customer who shares it while driving over
 * tells the kitchen when they are close (start the bag) and is checked in
 * when they pull up. Only the distance is kept, never the position.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            // Close enough for the kitchen to start, and close enough to count as here.
            $table->unsignedSmallInteger('drive_thru_approach_m')->default(1500);
            $table->unsignedSmallInteger('drive_thru_arrival_m')->default(120);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('customer_distance_m')->nullable();
            $table->timestamp('customer_located_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['customer_distance_m', 'customer_located_at']);
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['drive_thru_approach_m', 'drive_thru_arrival_m']);
        });
    }
};
