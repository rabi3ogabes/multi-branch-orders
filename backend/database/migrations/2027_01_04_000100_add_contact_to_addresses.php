<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A delivery address carries who to call at the door and the car parked
 * there: the phone (encrypted, as the street is) and the car's plate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->text('phone')->nullable()->after('directions');
            $table->string('car_plate', 15)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropColumn(['phone', 'car_plate']);
        });
    }
};
