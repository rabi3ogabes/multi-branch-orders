<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The visual dish builder: a product is ordered the standard way (a list of
 * choices) or built on screen, layer by layer. Each option may carry the
 * picture it adds to the dish; a stacked dish's bun also has a top half.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('order_style', 16)->default('standard')->after('channels');
            $table->string('builder_scene', 16)->nullable()->after('order_style');
        });

        Schema::table('options', function (Blueprint $table) {
            $table->string('layer_path')->nullable()->after('is_active');
            $table->float('layer_aspect')->nullable()->after('layer_path');
            $table->string('layer_top_path')->nullable()->after('layer_aspect');
            $table->float('layer_top_aspect')->nullable()->after('layer_top_path');
        });
    }

    public function down(): void
    {
        Schema::table('options', function (Blueprint $table) {
            $table->dropColumn(['layer_path', 'layer_aspect', 'layer_top_path', 'layer_top_aspect']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['order_style', 'builder_scene']);
        });
    }
};
