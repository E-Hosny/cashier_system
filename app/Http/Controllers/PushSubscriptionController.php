<?php

namespace App\Http\Controllers;

use App\Support\WebPushGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = Auth::user();
        abort_unless($user, 401);
        abort_unless(WebPushGate::canManageSubscriptions($user), 403);

        $data = $request->validate([
            'endpoint' => 'required|url|max:768',
            'keys.p256dh' => 'required|string',
            'keys.auth' => 'required|string',
            'contentEncoding' => 'nullable|string|max:32',
            'device_name' => 'nullable|string|max:120',
        ]);

        $subscription = $user->updatePushSubscription(
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $data['contentEncoding'] ?? 'aes128gcm'
        );

        $subscription->forceFill([
            'device_name' => $data['device_name'] ?: $this->guessDeviceName((string) $request->userAgent()),
            'user_agent' => substr((string) $request->userAgent(), 0, 512),
        ])->save();

        return response()->json([
            'success' => true,
            'subscription' => [
                'id' => $subscription->id,
                'device_name' => $subscription->device_name,
                'endpoint' => $subscription->endpoint,
            ],
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = Auth::user();
        abort_unless($user, 401);
        abort_unless(WebPushGate::canManageSubscriptions($user), 403);

        $data = $request->validate([
            'endpoint' => 'required|string|max:768',
        ]);

        $user->deletePushSubscription($data['endpoint']);

        return response()->json(['success' => true]);
    }

    private function guessDeviceName(string $ua): string
    {
        $uaLower = strtolower($ua);
        $browser = match (true) {
            str_contains($uaLower, 'edg/') => 'Edge',
            str_contains($uaLower, 'chrome/') && ! str_contains($uaLower, 'edg/') => 'Chrome',
            str_contains($uaLower, 'firefox/') => 'Firefox',
            str_contains($uaLower, 'safari/') && ! str_contains($uaLower, 'chrome/') => 'Safari',
            default => 'متصفح',
        };
        $os = match (true) {
            str_contains($uaLower, 'android') => 'Android',
            str_contains($uaLower, 'iphone') || str_contains($uaLower, 'ipad') => 'iOS',
            str_contains($uaLower, 'windows') => 'Windows',
            str_contains($uaLower, 'mac os') => 'macOS',
            str_contains($uaLower, 'linux') => 'Linux',
            default => 'جهاز',
        };

        return $browser.' · '.$os;
    }
}
