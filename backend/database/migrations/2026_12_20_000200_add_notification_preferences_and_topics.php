<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 notifications hub.
 *
 * - customers: one switch per (purpose, channel). The two existing columns keep
 *   their meaning: push_opt_in is "order updates by push" (the app's push
 *   switch), wa_opt_in is the explicit WhatsApp marketing opt-in Meta requires.
 *   The three new switches default on: order updates are wanted by default,
 *   and marketing push can be turned off at any time.
 * - notification_logs: brand and branch, so the admin log and cost report can
 *   be scoped like every other tenant table.
 * - device_topics: which FCM topics (brand_12, area_34) each device token is
 *   subscribed to, so subscriptions can be diffed and undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('wa_order_updates')->default(true)->after('push_opt_in');
            $table->boolean('email_order_updates')->default(true)->after('wa_order_updates');
            $table->boolean('push_marketing')->default(true)->after('email_order_updates');
        });

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->after('brand_id')->constrained()->nullOnDelete();

            $table->index(['branch_id', 'created_at']);
            $table->index(['brand_id', 'created_at']);
        });

        Schema::create('device_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->string('topic', 64);
            $table->timestamp('created_at')->nullable();

            $table->unique(['device_id', 'topic']);
            $table->index('topic');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_topics');

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropIndex(['branch_id', 'created_at']);
            $table->dropIndex(['brand_id', 'created_at']);
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('brand_id');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['wa_order_updates', 'email_order_updates', 'push_marketing']);
        });
    }
};
