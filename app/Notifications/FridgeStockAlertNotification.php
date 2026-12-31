<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class FridgeStockAlertNotification extends Notification
{
    public const DELIVERY_DATABASE = 'database';

    public const DELIVERY_PUSH = 'push';

    public function __construct(
        public string $title,
        public string $body,
        public ?string $url = null,
        public string $delivery = self::DELIVERY_DATABASE,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->delivery === self::DELIVERY_PUSH
            ? [WebPushChannel::class]
            : ['database'];
    }

    /**
     * @return array{title: string, body: string, url: string, image_urls: list<string>}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url ?: url('/raw-materials?tab=fridge&view_scope=central'),
            'image_urls' => [],
        ];
    }

    public function toWebPush(object $notifiable, self $notification): WebPushMessage
    {
        $url = $this->url ?: url('/raw-materials?tab=fridge&view_scope=central');

        return (new WebPushMessage)
            ->title($this->title)
            ->body($this->body)
            ->icon(url('/icons/icon-192x192.png'))
            ->badge(url('/icons/icon-96x96.png'))
            ->dir('rtl')
            ->lang('ar')
            ->tag('fridge-stock-alert-'.uniqid('', true))
            ->renotify(true)
            ->requireInteraction(true)
            ->vibrate([160, 80, 160])
            ->data(['url' => $url])
            ->options([
                'TTL' => 86400,
                'urgency' => 'high',
            ]);
    }
}
