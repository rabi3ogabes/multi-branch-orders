<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A coupon can be shown on the store's home as an offer, with a headline
 * in each language. Off by default: codes stay private unless HQ says so.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false)->after('is_active');
            $table->string('headline_en', 80)->nullable()->after('is_featured');
            $table->string('headline_ar', 80)->nullable()->after('headline_en');
            $table->index(['is_featured', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropIndex(['is_featured', 'is_active']);
            $table->dropColumn(['is_featured', 'headline_en', 'headline_ar']);
        });
    }
};
