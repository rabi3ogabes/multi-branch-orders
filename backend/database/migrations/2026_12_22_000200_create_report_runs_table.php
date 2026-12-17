<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per automated report per period per recipient (weekly brand
 * reports, monthly HQ reports). The unique key makes sending idempotent:
 * a run is claimed before it is sent, so a rerun of the scheduler, or two
 * servers, never send the same report twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16); // weekly | monthly
            $table->string('period', 16); // weekly: the Monday (Y-m-d); monthly: Y-m
            $table->string('scope_key', 40); // brand:{id} | company:{id}
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 12)->nullable(); // push | whatsapp that got through, if any
            $table->boolean('emailed')->default(false);
            $table->json('meta')->nullable(); // the headline figures sent
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['kind', 'period', 'scope_key', 'user_id']);
            $table->index(['company_id', 'kind', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_runs');
    }
};
