<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoGameRun extends Model
{
    protected $fillable = [
        'promo_game_id',
        'session_code',
        'device_id',
        'verify_code',
        'score',
        'prize_name',
        'prize_emoji',
        'points_required',
        'is_winner',
        'ip',
        'user_agent',
        'played_at',
    ];

    protected $casts = [
        'score' => 'integer',
        'points_required' => 'integer',
        'is_winner' => 'boolean',
        'played_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(PromoGame::class, 'promo_game_id');
    }
}
