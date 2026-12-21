<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The signature motion piece on a brand's storefront (HeroMotion). Empty
 * means automatic: the app shows the piece the brand's name suggests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->string('hero_motion', 20)->nullable()->after('colors');
        });
    }

    public function down(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->dropColumn('hero_motion');
        });
    }
};
