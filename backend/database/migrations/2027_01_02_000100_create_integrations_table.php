<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Providers HQ manages in the admin (e-mail, push, SMS, WhatsApp, maps). The
 * settings column is encrypted with the app key. The active provider of a
 * channel replaces the server's own settings for it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 16);
            $table->string('driver', 32);
            $table->string('name', 80);
            $table->text('settings');
            $table->boolean('is_active')->default(false);
            $table->timestamp('checked_at')->nullable();
            $table->boolean('check_ok')->nullable();
            $table->string('check_message', 255)->nullable();
            $table->timestamps();

            $table->index(['channel', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrations');
    }
};
