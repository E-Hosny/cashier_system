<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('promo_games') && ! Schema::hasColumn('promo_games', 'loss_sound_path')) {
            Schema::table('promo_games', function (Blueprint $table) {
                $table->string('loss_sound_path')->nullable()->after('music_path');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('promo_games') && Schema::hasColumn('promo_games', 'loss_sound_path')) {
            Schema::table('promo_games', function (Blueprint $table) {
                $table->dropColumn('loss_sound_path');
            });
        }
    }
};
