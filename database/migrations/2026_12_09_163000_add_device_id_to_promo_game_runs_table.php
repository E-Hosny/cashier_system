<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_game_runs', function (Blueprint $table) {
            $table->string('device_id', 64)->nullable()->after('session_code')->index();
            $table->index(['promo_game_id', 'device_id']);
        });
    }

    public function down(): void
    {
        Schema::table('promo_game_runs', function (Blueprint $table) {
            $table->dropIndex(['promo_game_id', 'device_id']);
            $table->dropColumn('device_id');
        });
    }
};
