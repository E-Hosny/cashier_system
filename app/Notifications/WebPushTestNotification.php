<?php

namespace App\Notifications;

use App\Support\SinglePushSubscriptionNotifiable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class WebPushTestNotification extends Notification
{
    public const DELIVERY_DATABASE = 'database';

    public const DELIVERY_PUSH = 'push';

    public const DELIVERY_BOTH = 'both';

    /**
     * @param  list<string>  $imageUrls
     */
    public function __construct(
        public string $title = 'اختبار إشعار النظام',
        public string $body = 'هذا إشعار تجريبي من نظام الكاشير.',
        public ?string $url = null,
        public string $delivery = self::DELIVERY_BOTH,
        public array $imageUrls = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof SinglePushSubscriptionNotifiable) {
            return [WebPushChannel::class];
        }

        return match ($this->delivery) {
            self::DELIVERY_DATABASE => ['database'],
            self::DELIVERY_PUSH => [WebPushChannel::class],
            default => ['database', WebPushChannel::class],
        };
    }

    /**
     * @return array{title: string, body: string, url: string, image_urls: list<string>}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url ?: url('/dashboard'),
            'image_urls' => array_values($this->imageUrls),
        ];
    }

    public function toWebPush(object $notifiable, self $notification): WebPushMessage
    {
        $url = $this->url ?: url('/dashboard');

        // Unique tag + renotify so Android/Chrome alerts again instead of
        // silently replacing the previous notification with the same tag.
        $message = (new WebPushMessage)
            ->title($this->title)
            ->body($this->body)
            ->icon('/icons/icon-192x192.png')
            ->badge('/icons/icon-96x96.png')
            ->dir('rtl')
            ->lang('ar')
            ->tag('cashier-webpush-'.uniqid('', true))
            ->renotify(true)
            ->requireInteraction(true)
            ->data(['url' => $url])
            ->options(['TTL' => 3600]);

        $firstImage = $this->imageUrls[0] ?? null;
        if (is_string($firstImage) && $firstImage !== '') {
            $message->image($firstImage);
        }

        return $message;
    }
}
