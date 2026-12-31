<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fridge_pending_labels') && ! Schema::hasColumn('fridge_pending_labels', 'ingredient_mode')) {
            Schema::table('fridge_pending_labels', function (Blueprint $table) {
                $table->string('ingredient_mode', 16)->nullable()->after('unit_count');
            });
        }

        if (Schema::hasTable('fridge_pending_label_items') && ! Schema::hasColumn('fridge_pending_label_items', 'ingredient_mode')) {
            Schema::table('fridge_pending_label_items', function (Blueprint $table) {
                $table->string('ingredient_mode', 16)->nullable()->after('unit_count');
            });
        }

        if (Schema::hasTable('fridge_unit_barcodes') && ! Schema::hasColumn('fridge_unit_barcodes', 'ingredient_mode')) {
            Schema::table('fridge_unit_barcodes', function (Blueprint $table) {
                $table->string('ingredient_mode', 16)->nullable()->after('size');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fridge_unit_barcodes') && Schema::hasColumn('fridge_unit_barcodes', 'ingredient_mode')) {
            Schema::table('fridge_unit_barcodes', function (Blueprint $table) {
                $table->dropColumn('ingredient_mode');
            });
        }

        if (Schema::hasTable('fridge_pending_label_items') && Schema::hasColumn('fridge_pending_label_items', 'ingredient_mode')) {
            Schema::table('fridge_pending_label_items', function (Blueprint $table) {
                $table->dropColumn('ingredient_mode');
            });
        }

        if (Schema::hasTable('fridge_pending_labels') && Schema::hasColumn('fridge_pending_labels', 'ingredient_mode')) {
            Schema::table('fridge_pending_labels', function (Blueprint $table) {
                $table->dropColumn('ingredient_mode');
            });
        }
    }
};
