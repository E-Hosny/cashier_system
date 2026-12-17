<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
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
     * @return EloquentCollection<int, PushSubscription>
     */
    public function routeNotificationForWebPush(): EloquentCollection
    {
        return new EloquentCollection([$this->subscription]);
    }
}
