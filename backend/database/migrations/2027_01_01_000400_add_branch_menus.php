<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A branch serves its brand's shared menu, or its own. A branch's own menu is
 * categories and dishes that carry its branch_id; the shared menu's carry
 * none. Each dish may be limited to some channels (delivery, pickup,
 * drive-thru); null means all of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('menu_mode', 16)->default('shared')->after('tagline_ar');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('brand_id')->constrained()->cascadeOnDelete();
            $table->index(['brand_id', 'branch_id']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('brand_id')->constrained()->cascadeOnDelete();
            $table->json('channels')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn('channels');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['brand_id', 'branch_id']);
            $table->dropConstrainedForeignId('branch_id');
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('menu_mode');
        });
    }
};
