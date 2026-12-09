<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoGameReward extends Model
{
    protected $fillable = [
        'promo_game_id',
        'points_required',
        'prize_name',
        'prize_emoji',
        'win_title',
        'win_message',
        'win_subtitle',
        'claim_title',
        'claim_message',
        'over_title',
        'sort_order',
    ];

    protected $casts = [
        'points_required' => 'integer',
        'sort_order' => 'integer',
    ];

    public static function defaultMessages(string $prizeName = ''): array
    {
        $name = trim($prizeName) !== '' ? trim($prizeName) : 'الجائزة';

        return [
            'win_title' => 'مبروك من عم حسني!',
            'win_message' => 'كسبت '.$name,
            'win_subtitle' => 'وصلت {score} نقطة — كمّل عشان تكسب أكبر!',
            'claim_title' => 'عشان تستلم الجايزة',
            'claim_message' => 'خد الصورة اسكرين شوت وابعتها لعم حسني في كومنتات البوست',
            'over_title' => 'مبروك! كسبت 🎉',
        ];
    }

    public function resolvedMessages(): array
    {
        $defaults = self::defaultMessages((string) $this->prize_name);

        return [
            'win_title' => filled($this->win_title) ? $this->win_title : $defaults['win_title'],
            'win_message' => filled($this->win_message) ? $this->win_message : $defaults['win_message'],
            'win_subtitle' => filled($this->win_subtitle) ? $this->win_subtitle : $defaults['win_subtitle'],
            'claim_title' => filled($this->claim_title) ? $this->claim_title : $defaults['claim_title'],
            'claim_message' => filled($this->claim_message) ? $this->claim_message : $defaults['claim_message'],
            'over_title' => filled($this->over_title) ? $this->over_title : $defaults['over_title'],
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(PromoGame::class, 'promo_game_id');
    }
}
