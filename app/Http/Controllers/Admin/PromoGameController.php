<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PromoGame;
use App\Models\PromoGameReward;
use App\Models\PromoGameRun;
use App\Models\Tenant;
use App\Support\TenantFeatures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PromoGameController extends Controller
{
    public function edit(): Response
    {
        $this->abortUnlessCanManage();

        $game = $this->resolveGame();

        return Inertia::render('Admin/PromoGame/Edit', [
            'game' => [
                'id' => $game->id,
                'slug' => $game->slug,
                'title' => $game->title,
                'subtitle' => $game->subtitle,
                'rules_intro' => $game->rules_intro,
                'music_url' => $game->music_url,
                'has_music' => filled($game->music_path),
                'loss_sound_url' => $game->loss_sound_url,
                'has_loss_sound' => filled($game->loss_sound_path),
                'is_active' => $game->is_active,
                'starts_at' => optional($game->starts_at)?->format('Y-m-d\TH:i'),
                'ends_at' => optional($game->ends_at)?->format('Y-m-d\TH:i'),
                'public_url' => url('/play/'.$game->slug),
                'rewards' => $game->rewards->map(function (PromoGameReward $reward) {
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
                        'sort_order' => (int) $reward->sort_order,
                    ];
                })->values()->all(),
                'message_defaults' => PromoGameReward::defaultMessages('اسم الجائزة'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->abortUnlessCanManage();

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'rules_intro' => 'nullable|string|max:5000',
            'is_active' => 'boolean',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'rewards' => 'required|array|min:1',
            'rewards.*.points_required' => 'required|integer|min:1|max:100000',
            'rewards.*.prize_name' => 'required|string|max:255',
            'rewards.*.prize_emoji' => 'nullable|string|max:16',
            'rewards.*.win_title' => 'nullable|string|max:255',
            'rewards.*.win_message' => 'nullable|string|max:1000',
            'rewards.*.win_subtitle' => 'nullable|string|max:1000',
            'rewards.*.claim_title' => 'nullable|string|max:255',
            'rewards.*.claim_message' => 'nullable|string|max:2000',
            'rewards.*.over_title' => 'nullable|string|max:255',
        ]);

        $points = collect($validated['rewards'])->pluck('points_required');
        if ($points->count() !== $points->unique()->count()) {
            throw ValidationException::withMessages([
                'rewards' => 'لا تكرر نفس عدد النقاط لجائزتين.',
            ]);
        }

        $game = $this->resolveGame();

        DB::transaction(function () use ($game, $validated) {
            $game->update([
                'title' => $validated['title'],
                'subtitle' => $validated['subtitle'] ?? null,
                'rules_intro' => $validated['rules_intro'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
                'starts_at' => $validated['starts_at'] ?? null,
                'ends_at' => $validated['ends_at'] ?? null,
            ]);

            $game->rewards()->delete();

            $sorted = collect($validated['rewards'])
                ->sortBy('points_required')
                ->values();

            foreach ($sorted as $index => $reward) {
                $defaults = PromoGameReward::defaultMessages($reward['prize_name']);

                $game->rewards()->create([
                    'points_required' => (int) $reward['points_required'],
                    'prize_name' => $reward['prize_name'],
                    'prize_emoji' => $reward['prize_emoji'] ?? null,
                    'win_title' => filled($reward['win_title'] ?? null) ? $reward['win_title'] : $defaults['win_title'],
                    'win_message' => filled($reward['win_message'] ?? null) ? $reward['win_message'] : $defaults['win_message'],
                    'win_subtitle' => filled($reward['win_subtitle'] ?? null) ? $reward['win_subtitle'] : $defaults['win_subtitle'],
                    'claim_title' => filled($reward['claim_title'] ?? null) ? $reward['claim_title'] : $defaults['claim_title'],
                    'claim_message' => filled($reward['claim_message'] ?? null) ? $reward['claim_message'] : $defaults['claim_message'],
                    'over_title' => filled($reward['over_title'] ?? null) ? $reward['over_title'] : $defaults['over_title'],
                    'sort_order' => $index,
                ]);
            }
        });

        return back()->with('success', 'تم حفظ إعدادات اللعبة والجوائز.');
    }

    public function uploadMusic(Request $request): RedirectResponse
    {
        $this->abortUnlessCanManage();

        $request->validate([
            'music' => 'required|file|max:12288|mimes:mp3,wav,ogg,m4a,aac,mpeg,mpga,webm',
        ], [
            'music.required' => 'اختَر ملف صوتي أولاً.',
            'music.max' => 'حجم الملف كبير (الحد الأقصى 12 ميجا).',
            'music.mimes' => 'الصيغ المسموحة: mp3, wav, ogg, m4a, aac.',
        ]);

        $game = $this->resolveGame();
        $file = $request->file('music');
        $hadMusic = filled($game->music_path);

        if ($game->music_path && Storage::disk('public')->exists($game->music_path)) {
            Storage::disk('public')->delete($game->music_path);
        }

        $path = $file->store('promo-games/'.$game->id, 'public');
        $game->update(['music_path' => $path]);

        return back()->with(
            'success',
            $hadMusic
                ? 'تم استبدال مقطع الصوت. هيشتغل أثناء اللعب فقط.'
                : 'تم رفع مقطع الصوت. هيشتغل أثناء اللعب فقط.'
        );
    }

    public function deleteMusic(): RedirectResponse
    {
        $this->abortUnlessCanManage();

        $game = $this->resolveGame();

        if ($game->music_path && Storage::disk('public')->exists($game->music_path)) {
            Storage::disk('public')->delete($game->music_path);
        }

        $game->update(['music_path' => null]);

        return back()->with('success', 'تم حذف مقطع الصوت.');
    }

    public function uploadLossSound(Request $request): RedirectResponse
    {
        $this->abortUnlessCanManage();

        $request->validate([
            'loss_sound' => 'required|file|max:6144|mimes:mp3,wav,ogg,m4a,aac,mpeg,mpga,webm',
        ], [
            'loss_sound.required' => 'اختَر ملف صوت الخسارة أولاً.',
            'loss_sound.max' => 'حجم الملف كبير (الحد الأقصى 6 ميجا).',
            'loss_sound.mimes' => 'الصيغ المسموحة: mp3, wav, ogg, m4a, aac.',
        ]);

        $game = $this->resolveGame();
        $file = $request->file('loss_sound');
        $hadSound = filled($game->loss_sound_path);

        if ($game->loss_sound_path && Storage::disk('public')->exists($game->loss_sound_path)) {
            Storage::disk('public')->delete($game->loss_sound_path);
        }

        $path = $file->store('promo-games/'.$game->id.'/loss', 'public');
        $game->update(['loss_sound_path' => $path]);

        return back()->with(
            'success',
            $hadSound
                ? 'تم استبدال صوت الخسارة. هيشتغل عند الاصطدام فقط.'
                : 'تم رفع صوت الخسارة. هيشتغل عند الاصطدام فقط.'
        );
    }

    public function deleteLossSound(): RedirectResponse
    {
        $this->abortUnlessCanManage();

        $game = $this->resolveGame();

        if ($game->loss_sound_path && Storage::disk('public')->exists($game->loss_sound_path)) {
            Storage::disk('public')->delete($game->loss_sound_path);
        }

        $game->update(['loss_sound_path' => null]);

        return back()->with('success', 'تم حذف صوت الخسارة.');
    }

    public function scores(Request $request): Response
    {
        $this->abortUnlessCanManage();

        $game = $this->resolveGame();

        $filter = $request->string('filter')->toString() ?: 'winners';
        if (! in_array($filter, ['winners', 'all'], true)) {
            $filter = 'winners';
        }

        $search = trim((string) $request->get('q', ''));

        $query = PromoGameRun::query()
            ->where('promo_game_id', $game->id)
            ->when($filter === 'winners', fn ($q) => $q->where('is_winner', true))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('session_code', 'like', "%{$search}%")
                        ->orWhere('verify_code', 'like', "%{$search}%")
                        ->orWhere('device_id', 'like', "%{$search}%")
                        ->orWhere('prize_name', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('played_at');

        $deviceCounts = PromoGameRun::query()
            ->where('promo_game_id', $game->id)
            ->whereNotNull('device_id')
            ->where('device_id', '!=', '')
            ->selectRaw('device_id, COUNT(*) as device_runs')
            ->groupBy('device_id')
            ->pluck('device_runs', 'device_id');

        $runs = $query->paginate(30)->withQueryString()->through(function (PromoGameRun $run) use ($deviceCounts) {
            $deviceId = $run->device_id;

            return [
                'id' => $run->id,
                'session_code' => $run->session_code,
                'device_id' => $deviceId,
                'device_short' => $deviceId ? Str::upper(Str::substr($deviceId, -8)) : null,
                'device_runs' => $deviceId ? (int) ($deviceCounts[$deviceId] ?? 1) : null,
                'verify_code' => $run->verify_code,
                'score' => (int) $run->score,
                'prize_name' => $run->prize_name,
                'prize_emoji' => $run->prize_emoji,
                'is_winner' => (bool) $run->is_winner,
                'played_at' => optional($run->played_at)?->timezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                'played_at_ar' => optional($run->played_at)?->timezone(config('app.timezone'))->format('d/m/Y h:i:s A'),
                'ip' => $run->ip,
            ];
        });

        $stats = [
            'total' => PromoGameRun::where('promo_game_id', $game->id)->count(),
            'winners' => PromoGameRun::where('promo_game_id', $game->id)->where('is_winner', true)->count(),
            'devices' => PromoGameRun::where('promo_game_id', $game->id)
                ->whereNotNull('device_id')
                ->where('device_id', '!=', '')
                ->distinct('device_id')
                ->count('device_id'),
        ];

        return Inertia::render('Admin/PromoGame/Scores', [
            'game' => [
                'id' => $game->id,
                'title' => $game->title,
                'slug' => $game->slug,
            ],
            'filter' => $filter,
            'search' => $search,
            'stats' => $stats,
            'runs' => $runs,
        ]);
    }

    private function resolveGame(): PromoGame
    {
        $tenantId = Auth::user()?->tenant_id;

        // البحث بدون scope لأن السجل قد يكون اتنشأ سابقاً بـ tenant_id=null
        $game = PromoGame::withoutGlobalScopes()
            ->with('rewards')
            ->where('slug', 'juice-run')
            ->first();

        if ($game) {
            if ($tenantId && ! $game->tenant_id) {
                $game->update(['tenant_id' => $tenantId]);
            }

            return $game->load('rewards');
        }

        $now = now();

        $game = PromoGame::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'slug' => 'juice-run',
            'title' => 'تحدي أكواب عم حسني',
            'subtitle' => 'اجري، اجمع الأكواب، وتفادى العقبات!',
            'rules_intro' => "اضغط / المس الشاشة للقفز.\nاجمع أكواب العصير عشان تزود نقطك.\nلو لمست عقبة بتنتهي الجولة.\nكل ما زادت نقطك، تكسب جوائز أكبر من عم حسني!",
            'is_active' => true,
            'starts_at' => $now,
            'ends_at' => $now->copy()->addDays(2),
        ]);

        $defaults = [
            ['points_required' => 200, 'prize_name' => 'عصير برتقال', 'prize_emoji' => '🍊'],
            ['points_required' => 400, 'prize_name' => 'مانجا', 'prize_emoji' => '🥭'],
            ['points_required' => 500, 'prize_name' => 'وافل', 'prize_emoji' => '🧇'],
            ['points_required' => 700, 'prize_name' => 'ميلك شيك', 'prize_emoji' => '🥤'],
        ];

        foreach ($defaults as $index => $reward) {
            $game->rewards()->create([
                ...$reward,
                ...PromoGameReward::defaultMessages($reward['prize_name']),
                'sort_order' => $index,
            ]);
        }

        return $game->load('rewards');
    }

    private function abortUnlessCanManage(): void
    {
        $user = Auth::user();
        abort_unless($user?->canAny(['tenant.settings', 'offers.manage']), 403);

        $tenant = $user?->tenant_id ? Tenant::find($user->tenant_id) : null;
        abort_unless(TenantFeatures::for($tenant)['promo_juice_run'] ?? false, 403);
    }
}
