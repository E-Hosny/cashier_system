<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('promo_games') && ! Schema::hasColumn('promo_games', 'music_path')) {
            Schema::table('promo_games', function (Blueprint $table) {
                $table->string('music_path')->nullable()->after('rules_intro');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('promo_games') && Schema::hasColumn('promo_games', 'music_path')) {
            Schema::table('promo_games', function (Blueprint $table) {
                $table->dropColumn('music_path');
            });
        }
    }
};
