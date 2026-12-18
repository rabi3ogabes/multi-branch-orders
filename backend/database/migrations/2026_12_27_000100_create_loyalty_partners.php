<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loyalty partners: other systems of the company (the drive-thru) that earn
 * and spend the same points balance, by the customer's phone, over a signed
 * server-to-server API. Their ledger rows carry the partner and the
 * partner's own order reference, so every movement stays explained and a
 * repeated call changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('key', 40)->unique();
            $table->text('secret');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('loyalty_ledger', function (Blueprint $table) {
            $table->foreignId('partner_id')->nullable()->after('order_id')->constrained('loyalty_partners')->nullOnDelete();
            $table->string('external_ref', 100)->nullable()->after('partner_id');
            $table->index(['partner_id', 'external_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_ledger', function (Blueprint $table) {
            $table->dropIndex(['partner_id', 'external_ref']);
            $table->dropConstrainedForeignId('partner_id');
            $table->dropColumn('external_ref');
        });
        Schema::dropIfExists('loyalty_partners');
    }
};
