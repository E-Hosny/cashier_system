<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_game_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_game_id')->constrained('promo_games')->cascadeOnDelete();
            $table->string('session_code', 32)->index();
            $table->string('verify_code', 12)->index();
            $table->unsignedInteger('score')->default(0);
            $table->string('prize_name')->nullable();
            $table->string('prize_emoji', 16)->nullable();
            $table->unsignedInteger('points_required')->nullable();
            $table->boolean('is_winner')->default(false)->index();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('played_at')->index();
            $table->timestamps();

            $table->index(['promo_game_id', 'played_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_game_runs');
    }
};
