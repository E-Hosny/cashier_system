<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fridge_product_configs') && ! Schema::hasColumn('fridge_product_configs', 'stock_alert_qty')) {
            Schema::table('fridge_product_configs', function (Blueprint $table) {
                $table->decimal('stock_alert_qty', 12, 4)->nullable()->after('shelf_life_days');
            });
        }

        if (! Schema::hasTable('fridge_stock_alert_recipients')) {
            Schema::create('fridge_stock_alert_recipients', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->timestamps();
                $table->unique(['tenant_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('fridge_stock_alert_states')) {
            Schema::create('fridge_stock_alert_states', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('branch_id')->index();
                $table->unsignedBigInteger('fridge_product_config_id')->index();
                $table->boolean('alerted')->default(false);
                $table->timestamps();
                $table->unique(['branch_id', 'fridge_product_config_id'], 'fridge_stock_alert_state_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fridge_stock_alert_states');
        Schema::dropIfExists('fridge_stock_alert_recipients');

        if (Schema::hasTable('fridge_product_configs') && Schema::hasColumn('fridge_product_configs', 'stock_alert_qty')) {
            Schema::table('fridge_product_configs', function (Blueprint $table) {
                $table->dropColumn('stock_alert_qty');
            });
        }
    }
};
