<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fridge_product_ingredient_rules') && ! Schema::hasColumn('fridge_product_ingredient_rules', 'show_on_coding')) {
            Schema::table('fridge_product_ingredient_rules', function (Blueprint $table) {
                $table->boolean('show_on_coding')->default(false)->after('deduct_on_sale');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fridge_product_ingredient_rules') && Schema::hasColumn('fridge_product_ingredient_rules', 'show_on_coding')) {
            Schema::table('fridge_product_ingredient_rules', function (Blueprint $table) {
                $table->dropColumn('show_on_coding');
            });
        }
    }
};
