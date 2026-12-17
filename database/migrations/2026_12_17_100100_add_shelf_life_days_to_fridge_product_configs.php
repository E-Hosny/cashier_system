<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fridge_product_configs')) {
            return;
        }

        Schema::table('fridge_product_configs', function (Blueprint $table) {
            if (! Schema::hasColumn('fridge_product_configs', 'shelf_life_days')) {
                $table->unsignedSmallInteger('shelf_life_days')
                    ->nullable()
                    ->after('fifo_cashier_alert_enabled');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('fridge_product_configs')) {
            return;
        }

        Schema::table('fridge_product_configs', function (Blueprint $table) {
            if (Schema::hasColumn('fridge_product_configs', 'shelf_life_days')) {
                $table->dropColumn('shelf_life_days');
            }
        });
    }
};
