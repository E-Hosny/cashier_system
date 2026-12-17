<?php

namespace App\Support;

use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\PushSubscription;

/**
 * هدف إشعار Web Push لجهاز (اشتراك) واحد فقط.
 */
class SinglePushSubscriptionNotifiable
{
    use Notifiable;

    public function __construct(public PushSubscription $subscription) {}

    /**
     * @return \Illuminate\Support\Collection<int, PushSubscription>
     */
    public function routeNotificationForWebPush(): \Illuminate\Support\Collection
    {
        return collect([$this->subscription]);
    }
}
