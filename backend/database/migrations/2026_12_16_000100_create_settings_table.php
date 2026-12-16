<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            // global | company | brand | branch (see SettingLevel).
            $table->string('scope_type', 20);
            // Null only for the global level.
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('key', 120);
            $table->json('value')->nullable();
            $table->timestamps();

            // One value per key per scope. NULLS NOT DISTINCT so the global
            // level (scope_id = null) can't hold duplicates on PostgreSQL.
            $table->unique(['scope_type', 'scope_id', 'key'])->nullsNotDistinct();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
