<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A branch's own look. Each field is optional: an empty one follows the
 * brand. A branch manager's change waits for HQ (a branch_look request).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('name_ar');
            $table->string('cover_path')->nullable()->after('logo_path');
            $table->json('colors')->nullable()->after('cover_path');
            $table->string('tagline_en', 140)->nullable()->after('colors');
            $table->string('tagline_ar', 140)->nullable()->after('tagline_en');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['logo_path', 'cover_path', 'colors', 'tagline_en', 'tagline_ar']);
        });
    }
};
