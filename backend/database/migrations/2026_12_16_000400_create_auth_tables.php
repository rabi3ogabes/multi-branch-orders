<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20);
            // HMAC of the code: the plain code never touches the database.
            $table->string('code_hash', 64);
            $table->string('channel', 12)->default('sms');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['phone', 'created_at']);
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The Sanctum token this device signed in with. Signing out removes both.
            $table->unsignedBigInteger('token_id')->nullable()->index();
            $table->string('fcm_token', 512);
            $table->string('platform', 12); // android | ios | web
            $table->string('app', 12);      // restaurant | driver | customer
            $table->string('app_version', 20)->nullable();
            $table->string('locale', 5)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique('fcm_token');
            $table->index(['user_id', 'app']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
        Schema::dropIfExists('otp_codes');
    }
};
