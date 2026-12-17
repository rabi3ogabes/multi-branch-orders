<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Driver dispatch: driver profiles, shifts, the sampled location history,
 * trips (a batch is a trip with several orders), offers, earnings and the
 * driver cash ledger, plus the delivery columns on orders.
 *
 * Money is in integer minor units, times are UTC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('vehicle', 12)->default('motorbike');
            $table->string('status', 12)->default('offline')->index();
            $table->decimal('rating', 3, 2)->default(5.00);
            $table->integer('cash_in_hand')->default(0);
            // Above this, no new cash orders are offered. Null: no limit.
            $table->integer('cash_limit')->nullable();
            $table->decimal('last_lat', 10, 7)->nullable();
            $table->decimal('last_lng', 10, 7)->nullable();
            $table->smallInteger('last_heading')->nullable();
            $table->decimal('last_speed_kmh', 5, 1)->nullable();
            $table->unsignedTinyInteger('last_battery')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamp('last_order_at')->nullable();
            $table->unsignedBigInteger('current_shift_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('driver_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('orders_count')->default(0);
            $table->decimal('distance_km', 7, 2)->default(0);
            $table->integer('earnings')->default(0);
            $table->integer('cash_collected')->default(0);
            $table->integer('cash_handed_in')->default(0);
            $table->timestamp('reconciled_at')->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'started_at']);
        });

        Schema::table('drivers', function (Blueprint $table) {
            $table->foreign('current_shift_id')->references('id')->on('driver_shifts')->nullOnDelete();
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->string('status', 12)->index();
            $table->timestamp('dispatch_at');
            $table->decimal('search_radius_km', 5, 2);
            $table->unsignedTinyInteger('misses')->default(0);
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('arrived_branch_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->string('alert_reason', 16)->nullable();
            $table->decimal('distance_km', 6, 2)->nullable();
            $table->integer('earnings')->default(0);
            $table->timestamps();

            $table->index(['branch_id', 'status']);
            $table->index(['driver_id', 'status']);
            $table->index(['company_id', 'completed_at']);
        });

        Schema::create('driver_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->decimal('accuracy_m', 7, 1)->nullable();
            $table->decimal('speed_kmh', 5, 1)->nullable();
            $table->smallInteger('heading')->nullable();
            $table->unsignedTinyInteger('battery')->nullable();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['driver_id', 'recorded_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('trip_id')->nullable()->after('driver_id')->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('trip_sequence')->nullable()->after('trip_id');
            $table->timestamp('arrived_at')->nullable()->after('promised_at');
            $table->string('proof_method', 8)->nullable();
            $table->string('proof_photo_path')->nullable();
            $table->integer('cash_collected')->nullable();
            $table->string('failed_reason', 40)->nullable();
        });

        Schema::create('driver_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10);
            $table->decimal('score', 8, 3);
            $table->unsignedInteger('eta_to_branch_s');
            $table->integer('earnings');
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->string('decline_reason', 120)->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at']);
            $table->index(['driver_id', 'status']);
            $table->index(['trip_id', 'status']);
        });

        Schema::create('driver_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('driver_shifts')->nullOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 12);
            $table->integer('amount');
            $table->timestamp('earned_at');
            $table->timestamps();

            $table->index(['driver_id', 'earned_at']);
        });

        Schema::create('driver_cash_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('driver_shifts')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);
            // Signed: collected +, handed in −.
            $table->integer('amount');
            $table->integer('balance_after');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['driver_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_cash_ledger');
        Schema::dropIfExists('driver_earnings');
        Schema::dropIfExists('driver_offers');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trip_id');
            $table->dropColumn(['trip_sequence', 'arrived_at', 'proof_method', 'proof_photo_path', 'cash_collected', 'failed_reason']);
        });

        Schema::dropIfExists('driver_locations');
        Schema::dropIfExists('trips');

        Schema::table('drivers', function (Blueprint $table) {
            $table->dropForeign(['current_shift_id']);
        });

        Schema::dropIfExists('driver_shifts');
        Schema::dropIfExists('drivers');
    }
};
