<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_game_rewards', function (Blueprint $table) {
            $table->string('win_title')->nullable()->after('prize_emoji');
            $table->text('win_message')->nullable()->after('win_title');
            $table->text('win_subtitle')->nullable()->after('win_message');
            $table->string('claim_title')->nullable()->after('win_subtitle');
            $table->text('claim_message')->nullable()->after('claim_title');
            $table->string('over_title')->nullable()->after('claim_message');
        });

        $rewards = DB::table('promo_game_rewards')->select('id', 'prize_name')->get();
        foreach ($rewards as $reward) {
            DB::table('promo_game_rewards')->where('id', $reward->id)->update([
                'win_title' => 'مبروك من عم حسني!',
                'win_message' => 'كسبت '.$reward->prize_name,
                'win_subtitle' => 'وصلت {score} نقطة — كمّل عشان تكسب أكبر!',
                'claim_title' => 'عشان تستلم الجايزة',
                'claim_message' => 'خد الصورة اسكرين شوت وابعتها لعم حسني في كومنتات البوست',
                'over_title' => 'مبروك! كسبت 🎉',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('promo_game_rewards', function (Blueprint $table) {
            $table->dropColumn([
                'win_title',
                'win_message',
                'win_subtitle',
                'claim_title',
                'claim_message',
                'over_title',
            ]);
        });
    }
};
