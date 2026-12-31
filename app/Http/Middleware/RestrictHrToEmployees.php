<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictHrToEmployees
{
    /**
     * مسؤول الموظفين يصل للوحة التحكم وصفحة الموظفين والملف الشخصي،
     * وأي شاشة إضافية تُمنح له صراحة عبر الصلاحيات (مثل مراقبة التلاجة).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->isHrOnly()) {
            return $next($request);
        }

        if ($request->routeIs([
            'dashboard',
            'admin.employees.*',
            'admin.closing-photo-reports.browse',
            'admin.closing-photo-reports.shortages',
            'admin.fridge-monitor.*',
            'admin.fridge-waste.*',
            'profile.show',
            'user-profile-information.update',
            'user-password.update',
            'current-user.destroy',
            'current-user-photo.destroy',
            'password.confirm',
            'password.confirmation',
            'two-factor.*',
            'logout',
        ])) {
            return $next($request);
        }

        // صلاحيات إضافية تُمنح لدور مسؤول الموظفين لازم تفتح صفحاتها، مش تترجع لصفحة الموظفين.
        if (
            $request->routeIs('admin.fridge-monitor.*')
            && $user->can('inventory.fridge_monitor')
        ) {
            return $next($request);
        }

        if (
            $request->routeIs('admin.fridge-waste.*')
            && $user->can('inventory.fridge_waste')
        ) {
            return $next($request);
        }

        return redirect()->route('admin.employees.index')
            ->with('error', 'هذا الحساب مخصص لمتابعة الموظفين فقط.');
    }
}
