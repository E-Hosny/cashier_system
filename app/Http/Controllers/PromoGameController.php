<?php

namespace App\Http\Controllers;

use App\Models\PromoGame;
use App\Models\PromoGameRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PromoGameController extends Controller
{
    public function play(string $slug = 'juice-run'): Response
    {
        $game = PromoGame::withoutGlobalScopes()
            ->with('rewards')
            ->where('slug', $slug)
            ->first();

        $logoUrl = asset('images/am-hosny-logo.png');

        if (! $game) {
            return Inertia::render('Public/JuiceRunGame', [
                'game' => null,
                'unavailableReason' => 'اللعبة غير متاحة حالياً.',
            ]);
        }

        if (! $game->isLive()) {
            return Inertia::render('Public/JuiceRunGame', [
                'game' => $game->publicPayload($logoUrl),
                'unavailableReason' => 'انتهت فترة اللعبة أو لم تبدأ بعد. شكراً لمشاركتك مع عم حسني!',
            ]);
        }

        return Inertia::render('Public/JuiceRunGame', [
            'game' => $game->publicPayload($logoUrl),
            'unavailableReason' => null,
        ]);
    }

    public function submitScore(Request $request, string $slug = 'juice-run'): JsonResponse
    {
        $game = PromoGame::withoutGlobalScopes()
            ->with('rewards')
            ->where('slug', $slug)
            ->first();

        if (! $game || ! $game->isLive()) {
            return response()->json(['ok' => false, 'message' => 'اللعبة غير متاحة'], 404);
        }

        $data = $request->validate([
            'score' => ['required', 'integer', 'min:0', 'max:500000'],
            'session_code' => ['required', 'string', 'min:8', 'max:32'],
            'device_id' => ['nullable', 'string', 'min:8', 'max:64'],
        ]);

        $score = (int) $data['score'];
        $sessionCode = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $data['session_code']));
        $sessionCode = Str::limit($sessionCode, 32, '');

        $deviceId = Str::lower(preg_replace('/[^A-Za-z0-9\-_]/', '', (string) ($data['device_id'] ?? '')));
        $deviceId = Str::limit($deviceId, 64, '');
        if ($deviceId === '') {
            $deviceId = null;
        }

        $prize = $game->rewards
            ->filter(fn ($r) => $score >= (int) $r->points_required)
            ->sortByDesc('points_required')
            ->first();

        $isWinner = $prize !== null;
        $verifyCode = Str::upper(Str::random(8));
        $playedAt = now();

        $run = PromoGameRun::create([
            'promo_game_id' => $game->id,
            'session_code' => $sessionCode,
            'device_id' => $deviceId,
            'verify_code' => $verifyCode,
            'score' => $score,
            'prize_name' => $prize?->prize_name,
            'prize_emoji' => $prize?->prize_emoji,
            'points_required' => $prize?->points_required,
            'is_winner' => $isWinner,
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'played_at' => $playedAt,
        ]);

        $deviceRuns = $deviceId
            ? PromoGameRun::where('promo_game_id', $game->id)->where('device_id', $deviceId)->count()
            : 1;

        return response()->json([
            'ok' => true,
            'run' => [
                'id' => $run->id,
                'session_code' => $run->session_code,
                'device_id' => $run->device_id,
                'device_runs' => $deviceRuns,
                'verify_code' => $run->verify_code,
                'score' => $run->score,
                'is_winner' => $run->is_winner,
                'prize_name' => $run->prize_name,
                'prize_emoji' => $run->prize_emoji,
                'played_at' => $run->played_at->timezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                'played_at_ar' => $run->played_at->timezone(config('app.timezone'))->format('d/m/Y h:i:s A'),
            ],
        ]);
    }
}
