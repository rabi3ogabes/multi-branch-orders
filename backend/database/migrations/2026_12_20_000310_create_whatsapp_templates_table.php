<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Message templates synced from the WhatsApp Business Account. Meta owns them (they are
 * created and approved there); the platform only reads them and may switch one off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->string('meta_id', 40)->nullable();
            $table->string('name', 512);
            $table->string('language', 15);
            $table->string('category', 20);
            $table->string('status', 20);
            $table->json('components');
            $table->unsignedTinyInteger('body_param_count')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['name', 'language']);
            $table->index(['status', 'enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_templates');
    }
};
