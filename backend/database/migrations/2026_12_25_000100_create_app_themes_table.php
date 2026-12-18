<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event themes: for a Qatar occasion (National Day, Ramadan, Eid…) HQ sets
 * the store's colours, a banner and the customer app's icon, for a window
 * of dates. Outside every window the store wears the Sufra default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_themes', function (Blueprint $table) {
            $table->id();
            $table->string('preset', 32);
            $table->string('name_en', 80);
            $table->string('name_ar', 80);
            $table->string('headline_en', 120)->nullable();
            $table->string('headline_ar', 120)->nullable();
            $table->string('primary_color', 7);
            $table->string('accent_color', 7);
            $table->string('icon', 24)->default('default');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_themes');
    }
};
