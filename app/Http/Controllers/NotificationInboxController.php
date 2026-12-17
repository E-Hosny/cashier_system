<?php

namespace App\Http\Controllers;

use App\Support\WebPushGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class NotificationInboxController extends Controller
{
    public function index(Request $request): Response
    {
        $user = Auth::user();
        abort_unless(WebPushGate::canReceiveInbox($user), 403);

        $notifications = $user->notifications()
            ->latest()
            ->paginate(30)
            ->through(fn (DatabaseNotification $n) => $this->transform($n));

        return Inertia::render('Notifications/Index', [
            'notifications' => $notifications,
        ]);
    }

    public function markAsRead(string $notification): RedirectResponse
    {
        $user = Auth::user();
        abort_unless(WebPushGate::canReceiveInbox($user), 403);

        $item = $user->notifications()->whereKey($notification)->firstOrFail();
        if ($item->unread()) {
            $item->markAsRead();
        }

        return back();
    }

    public function markAllAsRead(): RedirectResponse
    {
        $user = Auth::user();
        abort_unless(WebPushGate::canReceiveInbox($user), 403);

        $user->unreadNotifications->markAsRead();

        return back()->with('success', 'تم تعليم كل الإشعارات كمقروءة.');
    }

    /**
     * @return array{
     *   id: string,
     *   title: string,
     *   body: string,
     *   url: string|null,
     *   image_urls: list<string>,
     *   read_at: string|null,
     *   created_at: string|null,
     *   is_unread: bool
     * }
     */
    private function transform(DatabaseNotification $n): array
    {
        $data = is_array($n->data) ? $n->data : [];
        $imageUrls = [];

        if (! empty($data['image_urls']) && is_array($data['image_urls'])) {
            $imageUrls = array_values(array_filter(array_map('strval', $data['image_urls'])));
        } elseif (! empty($data['image_url'])) {
            // توافق مع الإشعارات القديمة ذات صورة واحدة
            $imageUrls = [(string) $data['image_url']];
        }

        return [
            'id' => (string) $n->id,
            'title' => (string) ($data['title'] ?? 'إشعار'),
            'body' => (string) ($data['body'] ?? ''),
            'url' => isset($data['url']) ? (string) $data['url'] : null,
            'image_urls' => $imageUrls,
            'read_at' => optional($n->read_at)?->format('Y-m-d H:i'),
            'created_at' => optional($n->created_at)?->format('Y-m-d H:i'),
            'is_unread' => $n->read_at === null,
        ];
    }
}
