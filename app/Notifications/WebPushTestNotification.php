<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class WebPushTestNotification extends Notification
{
    public function __construct(
        public string $title = 'اختبار إشعار النظام',
        public string $body = 'هذا إشعار تجريبي من نظام الكاشير.',
        public ?string $url = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, self $notification): WebPushMessage
    {
        $url = $this->url ?: url('/dashboard');

        return (new WebPushMessage)
            ->title($this->title)
            ->body($this->body)
            ->icon('/icons/icon-192x192.png')
            ->badge('/icons/icon-96x96.png')
            ->dir('rtl')
            ->lang('ar')
            ->tag('cashier-webpush-test')
            ->requireInteraction(true)
            ->data(['url' => $url])
            ->options(['TTL' => 3600]);
    }
}
