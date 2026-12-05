<?php

use App\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenants') && ! Schema::hasColumn('tenants', 'fridge_waste_enabled')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->boolean('fridge_waste_enabled')
                    ->default(false)
                    ->after('fridge_fifo_cashier_alert_enabled');
            });
        }

        app(PermissionSyncService::class)->sync();
    }

    public function down(): void
    {
        if (Schema::hasTable('tenants') && Schema::hasColumn('tenants', 'fridge_waste_enabled')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('fridge_waste_enabled');
            });
        }
    }
};
