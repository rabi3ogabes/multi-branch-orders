<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drive-thru: order ahead, drive up, tell the branch you are here, and the
 * bag comes to the car window. A branch turns it on and names its lanes; a
 * customer keeps their cars; an order keeps a snapshot of the car and when
 * the customer set off and arrived.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->boolean('drive_thru')->default(false);
            // [{"en": "Lane 1", "ar": "المسار 1"}, ...]
            $table->json('drive_thru_lanes')->nullable();
        });

        Schema::create('customer_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('plate', 15);
            $table->string('color', 30);
            $table->string('make', 40)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index('customer_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            // Encrypted snapshot of the car: {plate, color, make}.
            $table->text('vehicle')->nullable();
            $table->unsignedTinyInteger('lane')->nullable();
            $table->timestamp('customer_on_way_at')->nullable();
            $table->timestamp('customer_arrived_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['vehicle', 'lane', 'customer_on_way_at', 'customer_arrived_at']);
        });
        Schema::dropIfExists('customer_vehicles');
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['drive_thru', 'drive_thru_lanes']);
        });
    }
};
