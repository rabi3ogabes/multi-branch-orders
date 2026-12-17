<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp conversations: one contact per phone (its free service window and opt-out),
 * every inbound message once (Meta retries webhooks), and the single-use sign-in links
 * the ordering entry sends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->string('wa_id', 20)->index();
            $table->string('profile_name', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('locale', 5)->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            // Arrived from a click-to-WhatsApp ad: a 72-hour free entry point.
            $table->timestamp('ctwa_entry_at')->nullable();
            $table->timestamp('last_menu_at')->nullable();
            $table->timestamp('opted_out_at')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_inbound_messages', function (Blueprint $table) {
            $table->id();
            $table->string('wa_message_id', 128)->unique();
            $table->foreignId('whatsapp_contact_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->index(['whatsapp_contact_id', 'received_at']);
        });

        Schema::create('whatsapp_link_tokens', function (Blueprint $table) {
            $table->id();
            // SHA-256 of the token; the token itself only ever exists in the link.
            $table->char('token_hash', 64)->unique();
            $table->string('phone', 20);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_link_tokens');
        Schema::dropIfExists('whatsapp_inbound_messages');
        Schema::dropIfExists('whatsapp_contacts');
    }
};
