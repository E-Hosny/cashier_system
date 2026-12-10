<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class PromoGame extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'slug',
        'title',
        'subtitle',
        'rules_intro',
        'music_path',
        'loss_sound_path',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function rewards(): HasMany
    {
        return $this->hasMany(PromoGameReward::class)->orderBy('points_required')->orderBy('sort_order');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(PromoGameRun::class);
    }

    public function scopeLive($query)
    {
        $now = Carbon::now();

        return $query
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            });
    }

    public function isLive(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $now = Carbon::now();
        if ($this->starts_at && $this->starts_at->gt($now)) {
            return false;
        }
        if ($this->ends_at && $this->ends_at->lt($now)) {
            return false;
        }

        return true;
    }

    public function getMusicUrlAttribute(): ?string
    {
        if (! $this->music_path) {
            return null;
        }

        if (! Storage::disk('public')->exists($this->music_path)) {
            return null;
        }

        return asset('storage/'.$this->music_path);
    }

    public function getLossSoundUrlAttribute(): ?string
    {
        if (! $this->loss_sound_path) {
            return null;
        }

        if (! Storage::disk('public')->exists($this->loss_sound_path)) {
            return null;
        }

        return asset('storage/'.$this->loss_sound_path);
    }

    public function publicPayload(?string $logoUrl = null): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'rules_intro' => $this->rules_intro,
            'music_url' => $this->music_url,
            'loss_sound_url' => $this->loss_sound_url,
            'is_live' => $this->isLive(),
            'starts_at' => optional($this->starts_at)?->toIso8601String(),
            'ends_at' => optional($this->ends_at)?->toIso8601String(),
            'logo_url' => $logoUrl,
            'rewards' => $this->rewards->map(function (PromoGameReward $reward) {
                $messages = $reward->resolvedMessages();

                return [
                    'id' => $reward->id,
                    'points_required' => (int) $reward->points_required,
                    'prize_name' => $reward->prize_name,
                    'prize_emoji' => $reward->prize_emoji,
                    'win_title' => $messages['win_title'],
                    'win_message' => $messages['win_message'],
                    'win_subtitle' => $messages['win_subtitle'],
                    'claim_title' => $messages['claim_title'],
                    'claim_message' => $messages['claim_message'],
                    'over_title' => $messages['over_title'],
                ];
            })->values()->all(),
        ];
    }
}
