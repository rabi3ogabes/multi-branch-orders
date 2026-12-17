<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loyalty tiers: the qualifying points behind a customer's tier (base-rate
 * points of their delivered spend in the last 12 months) and when it was
 * last worked out. The ledger index serves points expiry (FIFO by date).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedInteger('tier_points')->default(0)->after('tier');
            $table->timestamp('tier_updated_at')->nullable()->after('tier_points');
        });

        Schema::table('loyalty_ledger', function (Blueprint $table) {
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_ledger', fn (Blueprint $table) => $table->dropIndex(['customer_id', 'created_at']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['tier_points', 'tier_updated_at']));
    }
};
