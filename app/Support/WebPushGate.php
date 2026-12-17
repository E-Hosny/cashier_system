<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;

class WebPushGate
{
    public static function tenantEnabled(?User $user): bool
    {
        if (! $user?->tenant_id) {
            return false;
        }

        return (bool) Tenant::query()
            ->whereKey($user->tenant_id)
            ->value('web_push_enabled');
    }

    public static function canManageSubscriptions(?User $user): bool
    {
        if (! $user || ! self::tenantEnabled($user)) {
            return false;
        }

        return $user->can('notifications.receive')
            || $user->can('notifications.webpush_test');
    }

    public static function canUseTestPage(?User $user): bool
    {
        if (! $user || ! self::tenantEnabled($user)) {
            return false;
        }

        return $user->can('notifications.webpush_test');
    }

    public static function canReceiveInbox(?User $user): bool
    {
        if (! $user || ! self::tenantEnabled($user)) {
            return false;
        }

        return $user->can('notifications.receive')
            || $user->hasRole('super admin');
    }
}
