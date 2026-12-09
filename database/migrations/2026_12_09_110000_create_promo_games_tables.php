<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug', 64)->unique()->default('juice-run');
            $table->string('title')->default('تحدي أكواب عم حسني');
            $table->string('subtitle')->nullable();
            $table->text('rules_intro')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('promo_game_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_game_id')->constrained('promo_games')->cascadeOnDelete();
            $table->unsignedInteger('points_required');
            $table->string('prize_name');
            $table->string('prize_emoji', 16)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['promo_game_id', 'points_required']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_game_rewards');
        Schema::dropIfExists('promo_games');
    }
};
