<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trigger campaigns: one company default per trigger (brand_id null), which a
 * brand may override with its own row. Broadcasts live in their own table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('trigger', 32);
            $table->string('name', 120);
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('cooldown_hours')->nullable(); // null: the trigger's default
            $table->json('params')->nullable();
            $table->json('reward')->nullable();
            $table->json('copy')->nullable(); // {en: {title, body}, ar: {title, body}}
            $table->timestamps();

            $table->unique(['company_id', 'brand_id', 'trigger']);
            $table->index(['company_id', 'trigger']);
        });

        // NULLs are distinct in a unique index, so the company default needs its own.
        DB::statement('CREATE UNIQUE INDEX campaigns_company_default_unique ON campaigns (company_id, "trigger") WHERE brand_id IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
