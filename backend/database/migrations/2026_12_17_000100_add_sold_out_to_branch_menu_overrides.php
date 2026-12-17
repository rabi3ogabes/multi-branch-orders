<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sold out with no end time, set from the restaurant app. Kept apart from
 * `is_available` (HQ's "sold at this branch"), so the kitchen can never
 * switch on an item the branch doesn't sell.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['branch_product', 'branch_option'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('sold_out')->default(false)->after('is_available');
            });
        }
    }

    public function down(): void
    {
        foreach (['branch_product', 'branch_option'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('sold_out');
            });
        }
    }
};
