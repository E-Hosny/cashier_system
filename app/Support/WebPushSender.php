<?php

namespace App\Support;

use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use NotificationChannels\WebPush\PushSubscription;
use NotificationChannels\WebPush\WebPushMessage;

class WebPushSender
{
    /**
     * @return array{success: bool, status: int|null, reason: string, expired: bool}
     */
    public static function sendToSubscription(PushSubscription $subscription, WebPushMessage $message): array
    {
        $auth = [
            'VAPID' => [
                'subject' => config('webpush.vapid.subject'),
                'publicKey' => config('webpush.vapid.public_key'),
                'privateKey' => config('webpush.vapid.private_key'),
            ],
        ];

        $encoding = $subscription->content_encoding ?? ContentEncoding::aes128gcm;
        if ($encoding instanceof ContentEncoding) {
            $encodingValue = $encoding->value;
        } else {
            $encodingValue = is_string($encoding) && $encoding !== ''
                ? $encoding
                : ContentEncoding::aes128gcm->value;
        }

        $webPush = new WebPush($auth);
        $webPush->queueNotification(
            new Subscription(
                $subscription->endpoint,
                $subscription->public_key,
                $subscription->auth_token,
                $encodingValue,
            ),
            json_encode($message->toArray(), JSON_UNESCAPED_UNICODE),
            $message->getOptions(),
        );

        $result = [
            'success' => false,
            'status' => null,
            'reason' => 'no report',
            'expired' => false,
        ];

        foreach ($webPush->flush() as $report) {
            $response = $report->getResponse();
            $result = [
                'success' => $report->isSuccess(),
                'status' => $response?->getStatusCode(),
                'reason' => (string) $report->getReason(),
                'expired' => $report->isSubscriptionExpired(),
            ];

            if ($report->isSubscriptionExpired()) {
                $subscription->delete();
            }
        }

        return $result;
    }
}
