<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tenants')) {
            return;
        }

        Schema::table('tenants', function (Blueprint $table) {
            if (! Schema::hasColumn('tenants', 'fridge_expiry_waste_enabled')) {
                $table->boolean('fridge_expiry_waste_enabled')
                    ->default(false)
                    ->after('fridge_waste_enabled');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tenants')) {
            return;
        }

        Schema::table('tenants', function (Blueprint $table) {
            if (Schema::hasColumn('tenants', 'fridge_expiry_waste_enabled')) {
                $table->dropColumn('fridge_expiry_waste_enabled');
            }
        });
    }
};
