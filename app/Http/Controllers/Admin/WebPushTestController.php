<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\WebPushTestNotification;
use App\Support\WebPushGate;
use App\Support\WebPushSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use NotificationChannels\WebPush\PushSubscription;

class WebPushTestController extends Controller
{
    public function index(): Response
    {
        abort_unless(WebPushGate::canUseTestPage(Auth::user()), 403);

        $tenantId = (int) Auth::user()->tenant_id;

        $subscriptions = PushSubscription::query()
            ->where('subscribable_type', (new User)->getMorphClass())
            ->whereIn('subscribable_id', User::query()->where('tenant_id', $tenantId)->select('id'))
            ->with(['subscribable:id,name,email'])
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (PushSubscription $s) => [
                'id' => $s->id,
                'device_name' => $s->device_name ?: 'جهاز بدون اسم',
                'user_agent' => $s->user_agent,
                'endpoint_hint' => $this->endpointHint($s->endpoint),
                'user_id' => (int) $s->subscribable_id,
                'user_name' => $s->subscribable?->name ?? '—',
                'user_email' => $s->subscribable?->email ?? '—',
                'updated_at' => optional($s->updated_at)?->format('Y-m-d H:i'),
                'is_mine' => (int) $s->subscribable_id === (int) Auth::id(),
            ])
            ->values();

        return Inertia::render('Admin/WebPush/Test', [
            'vapidPublicKey' => (string) config('webpush.vapid.public_key'),
            'subscriptions' => $subscriptions,
            'currentUserId' => (int) Auth::id(),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        abort_unless(WebPushGate::canUseTestPage(Auth::user()), 403);

        $data = $request->validate([
            'subscription_id' => 'required|integer|exists:push_subscriptions,id',
            'title' => 'required|string|max:120',
            'body' => 'required|string|max:500',
            'url' => 'nullable|string|max:500',
            'images' => 'nullable|array|max:8',
            'images.*' => 'image|mimes:jpeg,jpg,png,webp,gif|max:4096',
        ]);

        $tenantId = (int) Auth::user()->tenant_id;
        $subscription = PushSubscription::query()->findOrFail((int) $data['subscription_id']);

        if ($subscription->subscribable_type !== (new User)->getMorphClass()) {
            return back()->withErrors(['subscription_id' => 'اشتراك غير صالح.']);
        }

        $owner = User::query()
            ->whereKey((int) $subscription->subscribable_id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $owner) {
            return back()->withErrors(['subscription_id' => 'هذا الجهاز لا يخص حسابك.']);
        }

        $title = $data['title'];
        $body = $data['body'];
        $url = $data['url'] ?: url('/dashboard');
        $imageUrls = [];

        if ($request->hasFile('images')) {
            $diskName = $this->notificationImageDisk();
            $disk = Storage::disk($diskName);

            foreach ($request->file('images') as $file) {
                if (! $file) {
                    continue;
                }

                $path = $file->store(
                    'notification-images/'.$tenantId,
                    [
                        'disk' => $diskName,
                        'visibility' => 'public',
                    ]
                );

                if (! is_string($path) || $path === '') {
                    return back()->withErrors(['images' => 'تعذر رفع إحدى الصور.']);
                }

                $imageUrls[] = $disk->url($path);
            }
        }

        try {
            // Inbox archive for the device owner (images are for the inbox page)
            $owner->notify(new WebPushTestNotification(
                title: $title,
                body: $body,
                url: $url,
                delivery: WebPushTestNotification::DELIVERY_DATABASE,
                imageUrls: $imageUrls,
            ));

            $pushNotification = new WebPushTestNotification(
                title: $title,
                body: $body,
                url: $url,
                delivery: WebPushTestNotification::DELIVERY_PUSH,
                imageUrls: $imageUrls,
            );

            $report = WebPushSender::sendToSubscription(
                $subscription,
                $pushNotification->toWebPush($owner, $pushNotification),
            );

            Log::info('webpush.send', [
                'subscription_id' => $subscription->id,
                'user_id' => $owner->id,
                'success' => $report['success'],
                'status' => $report['status'],
                'reason' => $report['reason'],
                'expired' => $report['expired'],
            ]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['subscription_id' => 'تعذر إرسال الإشعار: '.$e->getMessage()]);
        }

        if (! ($report['success'] ?? false)) {
            $status = $report['status'] ?? 'n/a';
            $reason = $report['reason'] ?? 'unknown';

            return back()->withErrors([
                'subscription_id' => "فشل توصيل FCM (status={$status}): {$reason}. اطلب من المستخدم إعادة تفعيل الإشعارات من إعدادات الجهاز.",
            ]);
        }

        return back()->with(
            'success',
            'تم الحفظ في الصندوق، وFCM قبل الإشعار ('.$report['status'].'). لو الموبايل ما أظهره: افتح Chrome على الموقع وأعد تفعيل الإشعارات (اشتراك جديد).'
        );
    }

    private function endpointHint(string $endpoint): string
    {
        $host = parse_url($endpoint, PHP_URL_HOST) ?: 'push';
        $tail = substr($endpoint, -12);

        return $host.'…'.$tail;
    }

    /**
     * Spaces على السيرفر؛ public محلياً إذا لم يُضبط الـ bucket.
     */
    private function notificationImageDisk(): string
    {
        $bucket = config('filesystems.disks.spaces.bucket');

        return is_string($bucket) && $bucket !== '' ? 'spaces' : 'public';
    }
}
