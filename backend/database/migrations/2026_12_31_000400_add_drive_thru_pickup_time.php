<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drive-thru "at a time I choose": the customer's pickup time, when the
 * kitchen should start (pickup time less the prep time, set on accepting)
 * and when it was told to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('pickup_at')->nullable()->after('start_on_way');
            $table->timestamp('kitchen_start_at')->nullable()->after('pickup_at');
            $table->timestamp('kitchen_started_at')->nullable()->after('kitchen_start_at');
            $table->index(['status', 'kitchen_start_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'kitchen_start_at']);
            $table->dropColumn(['pickup_at', 'kitchen_start_at', 'kitchen_started_at']);
        });
    }
};
