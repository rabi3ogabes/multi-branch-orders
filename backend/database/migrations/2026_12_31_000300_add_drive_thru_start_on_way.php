<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drive-thru "start when I set off": the kitchen holds the order until the
 * customer says they are on their way (or their shared location or arrival
 * says so).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('start_on_way')->default(false)->after('vehicle');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('start_on_way');
        });
    }
};
