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
            if (! Schema::hasColumn('fridge_product_configs', 'fifo_cashier_alert_enabled')) {
                $table->boolean('fifo_cashier_alert_enabled')
                    ->default(true)
                    ->after('exclude_from_barcode_sale');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('fridge_product_configs')) {
            return;
        }

        Schema::table('fridge_product_configs', function (Blueprint $table) {
            if (Schema::hasColumn('fridge_product_configs', 'fifo_cashier_alert_enabled')) {
                $table->dropColumn('fifo_cashier_alert_enabled');
            }
        });
    }
};
