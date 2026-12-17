<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Schema;

/**
 * ميزات الـ tenant التي تتحكم في ظهور مجموعات الصلاحيات.
 * الوحدات الأساسية دائماً مفعّلة؛ الميزات الاختيارية تُقرأ من أعمدة الـ tenant.
 */
class TenantFeatures
{
    /**
     * @return array<string, bool>
     */
    public static function for(?Tenant $tenant): array
    {
        return [
            // وحدات أساسية — متاحة لكل tenant
            'products' => true,
            'offers' => true,
            'inventory' => true,
            'cashier' => true,
            'purchases' => true,
            'expenses' => true,
            'sales' => true,
            'employees' => true,
            'users' => true,
            'branches' => true,
            'display' => true,
            'feedback' => true,
            'job_applications' => true,
            'barista' => true,
            'tenant_settings' => true,

            // ميزات اختيارية مربوطة بإعدادات الـ tenant
            'closing_photos' => (bool) ($tenant?->closing_photo_reports_enabled),
            'fridge_barcode_sale' => (bool) ($tenant?->fridge_barcode_sale_enabled),
            'fridge_waste' => (bool) ($tenant?->fridge_barcode_sale_enabled)
                && (bool) ($tenant?->fridge_waste_enabled),
            // حملة مؤقتة — تُفعَّل فقط لتينانت عم حسني
            'promo_juice_run' => (bool) ($tenant?->promo_juice_run_enabled),
            'web_push' => (bool) ($tenant?->web_push_enabled),
        ];
    }

    /**
     * هل أي tenant في النظام مفعّل لهذه الميزة؟
     * تُستخدم عند منح الصلاحيات الافتراضية للأدوار المشتركة عالمياً.
     */
    public static function anyTenantHas(string $feature): bool
    {
        return match ($feature) {
            'closing_photos' => Tenant::query()->where('closing_photo_reports_enabled', true)->exists(),
            'fridge_barcode_sale' => Schema::hasColumn('tenants', 'fridge_barcode_sale_enabled')
                && Tenant::query()->where('fridge_barcode_sale_enabled', true)->exists(),
            'fridge_waste' => Schema::hasColumn('tenants', 'fridge_waste_enabled')
                && Tenant::query()
                    ->where('fridge_barcode_sale_enabled', true)
                    ->where('fridge_waste_enabled', true)
                    ->exists(),
            'promo_juice_run' => Schema::hasColumn('tenants', 'promo_juice_run_enabled')
                && Tenant::query()->where('promo_juice_run_enabled', true)->exists(),
            'web_push' => Schema::hasColumn('tenants', 'web_push_enabled')
                && Tenant::query()->where('web_push_enabled', true)->exists(),
            default => true,
        };
    }
}
