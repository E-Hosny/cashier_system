<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\BranchFridgeStock;
use App\Models\ClosingPhotoReportFridgeCount;
use App\Models\ClosingPhotoReportItem;
use App\Models\ClosingPhotoReportPhoto;
use App\Models\ClosingPhotoReportSubmission;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeDiscount;
use App\Models\FridgeProductConfig;
use App\Models\FridgeUnitBarcode;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ClosingPhotoReportService;
use App\Services\FridgeUnitBarcodeService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * بيانات محلية لتجربة تقفيلة التلاجة مع عجز بالباركود + مودال خصم الموظف.
 * php artisan db:seed --class=ClosingShortageDemoSeeder
 */
class ClosingShortageDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->findOrFail(1);
        $branch = Branch::query()
            ->where('tenant_id', $tenant->id)
            ->orderBy('id')
            ->firstOrFail();

        $tenant->update([
            'closing_photo_reports_enabled' => true,
            'fridge_barcode_sale_enabled' => true,
            'closing_shortages_enabled' => false, // ركّز التجربة على عجز التلاجة بالباركود
            // نافذة واسعة محليًا عشان التجربة في أي وقت
            'closing_evening_starts_at' => '00:00',
            'closing_evening_ends_at' => '23:59',
            'closing_dawn_starts_at' => '00:00',
            'closing_dawn_ends_at' => '23:59',
        ]);

        $configs = FridgeProductConfig::query()
            ->with('product:id,name')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->where('exclude_from_barcode_sale', false)
            ->orderBy('id')
            ->take(3)
            ->get();

        if ($configs->isEmpty()) {
            $this->command?->error('لا توجد إعدادات ثلاجة مناسبة للتجربة.');

            return;
        }

        // سهّل التجربة: جرد التقفيلة يظهر المنتجات الثلاثة دي بس
        FridgeProductConfig::query()
            ->where('tenant_id', $tenant->id)
            ->whereNotIn('id', $configs->pluck('id'))
            ->update(['exclude_from_closing_count' => true]);

        FridgeProductConfig::query()
            ->whereIn('id', $configs->pluck('id'))
            ->update(['exclude_from_closing_count' => false]);

        // عنصر صورة واحد مطلوب فقط — عشان تدخل جرد التلاجة فورًا بدون 21 صورة
        $eveningItems = ClosingPhotoReportItem::query()
            ->where('tenant_id', $tenant->id)
            ->where('closing_type', ClosingPhotoReportItem::TYPE_EVENING)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($eveningItems->isEmpty()) {
            $eveningItems = collect([ClosingPhotoReportItem::create([
                'tenant_id' => $tenant->id,
                'closing_type' => ClosingPhotoReportItem::TYPE_EVENING,
                'title' => 'صورة تجريبية للتلاجة',
                'description' => 'للتجربة المحلية فقط',
                'is_required' => true,
                'is_active' => true,
                'sort_order' => 1,
            ])]);
        } else {
            $firstId = $eveningItems->first()->id;
            ClosingPhotoReportItem::query()
                ->where('tenant_id', $tenant->id)
                ->where('closing_type', ClosingPhotoReportItem::TYPE_EVENING)
                ->update(['is_required' => false]);
            ClosingPhotoReportItem::query()->whereKey($firstId)->update(['is_required' => true]);
            $eveningItems = ClosingPhotoReportItem::query()->whereKey($firstId)->get();
        }

        $codes = app(FridgeUnitBarcodeService::class);
        $closingService = app(ClosingPhotoReportService::class);
        $businessDate = $closingService->businessDateFor()->toDateString();
        $userId = User::query()->where('tenant_id', $tenant->id)->orderBy('id')->value('id');
        $demoPlan = [
            // config index => عدد وحدات in_stock
            0 => 5, // جرب عجز: فعلي 3 → امسح 3 أكواد، الباقيين عجز
            1 => 4, // جرب عجز: فعلي 2
            2 => 3, // بدون عجز: فعلي 3
        ];

        $printed = [];

        DB::transaction(function () use (
            $tenant,
            $branch,
            $configs,
            $codes,
            $closingService,
            $businessDate,
            $userId,
            $eveningItems,
            $demoPlan,
            &$printed
        ) {
            $submission = $closingService->getOrCreateSubmission(
                $tenant,
                (int) $branch->id,
                ClosingPhotoReportItem::TYPE_EVENING,
                $businessDate,
                $userId
            );

            ClosingPhotoReportFridgeCount::query()->where('submission_id', $submission->id)->delete();

            if ($submission->fridge_shortage_discount_id) {
                EmployeeDiscount::query()->whereKey($submission->fridge_shortage_discount_id)->delete();
            }

            $submission->fridge_counted_at = null;
            $submission->fridge_shortage_employee_id = null;
            $submission->fridge_shortage_discount_id = null;
            $submission->fridge_shortage_amount = null;
            $submission->shortages_completed_at = null;
            $submission->completed_at = null;
            $submission->save();

            // حضّر موظفين بحضور ليوم العمل عشان قائمة مودال العجز
            $employees = Employee::query()
                ->where('tenant_id', $tenant->id)
                ->where('branch_id', $branch->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->take(3)
                ->get();

            if ($employees->isEmpty()) {
                $employees = collect([
                    Employee::create([
                        'tenant_id' => $tenant->id,
                        'branch_id' => $branch->id,
                        'name' => 'كاشير تجريبي 1',
                        'position' => 'كاشير',
                        'hourly_rate' => 20,
                        'salary_type' => Employee::SALARY_TYPE_HOURLY,
                        'is_active' => true,
                    ]),
                    Employee::create([
                        'tenant_id' => $tenant->id,
                        'branch_id' => $branch->id,
                        'name' => 'كاشير تجريبي 2',
                        'position' => 'كاشير',
                        'hourly_rate' => 22,
                        'salary_type' => Employee::SALARY_TYPE_HOURLY,
                        'is_active' => true,
                    ]),
                ]);
            }

            [$dayStart] = Employee::businessDayBoundsForAnchor($businessDate);
            foreach ($employees as $i => $employee) {
                if (! $employee->position) {
                    $employee->update(['position' => 'كاشير']);
                }

                $exists = EmployeeAttendance::query()
                    ->where('employee_id', $employee->id)
                    ->whereBetween('checkin_time', Employee::businessDayBoundsForAnchor($businessDate))
                    ->exists();

                if (! $exists) {
                    EmployeeAttendance::create([
                        'employee_id' => $employee->id,
                        'checkin_time' => $dayStart->copy()->addHours(2)->addMinutes($i * 5),
                        'checkout_time' => null,
                    ]);
                }
            }

            // صورة وهمية للبند المطلوب فقط (كفاية لفتح جرد التلاجة محليًا)
            $requiredItem = $eveningItems->first();
            ClosingPhotoReportPhoto::query()->updateOrCreate(
                [
                    'submission_id' => $submission->id,
                    'item_id' => $requiredItem->id,
                ],
                [
                    'path' => 'demo/closing-shortage-placeholder.jpg',
                    'original_name' => 'demo-closing.jpg',
                    'mime' => 'image/jpeg',
                    'size' => 128,
                    'uploaded_by' => $userId,
                ]
            );
            $closingService->refreshCompletion($submission);
            $submission->save();

            $day = Carbon::parse($businessDate)->startOfDay();

            foreach ($configs as $index => $config) {
                $want = $demoPlan[$index] ?? 3;

                FridgeUnitBarcode::query()
                    ->where('branch_id', $branch->id)
                    ->where('fridge_product_config_id', $config->id)
                    ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                    ->delete();

                // أي وحدات shortage قديمة من تجارب سابقة لهذا الكونفيج — نتركها، ونبني مخزون جديد
                $unitCodes = [];
                for ($i = 0; $i < $want; $i++) {
                    $codedAt = $day->copy()->subDays(min($i, 2))->setTime(9, 10 + $i);
                    $unit = FridgeUnitBarcode::create([
                        'tenant_id' => $tenant->id,
                        'fridge_pending_label_id' => null,
                        'fridge_product_config_id' => $config->id,
                        'product_id' => $config->product_id,
                        'size' => $config->size ?? '',
                        'unit_code' => $codes->generateUnitCode(),
                        'short_code' => $codes->generateShortCode((int) $branch->id),
                        'coded_at' => $codedAt,
                        'printed_at' => $codedAt,
                        'status' => FridgeUnitBarcode::STATUS_IN_STOCK,
                        'branch_id' => $branch->id,
                    ]);
                    $unitCodes[] = $unit->short_code.' ('.$unit->unit_code.')';
                }

                BranchFridgeStock::query()->updateOrCreate(
                    [
                        'branch_id' => $branch->id,
                        'product_id' => $config->product_id,
                        'size' => $config->size ?? '',
                    ],
                    [
                        'tenant_id' => $tenant->id,
                        'quantity' => $want,
                    ]
                );

                $printed[] = [
                    'config_id' => $config->id,
                    'product' => $config->product?->name ?? ('#'.$config->product_id),
                    'size' => $config->size ?? '',
                    'in_stock' => $want,
                    'codes' => $unitCodes,
                    'hint' => match ($index) {
                        0 => 'اكتب فعلي=3 ثم أدخل أي 3 أرقام رباعية من القائمة — الباقيين عجز',
                        1 => 'اكتب فعلي=2 ثم أدخل أي 2 رقم رباعي — الباقيين عجز',
                        default => 'اكتب فعلي=3 (بدون عجز) ولا تحتاج إدخال أكواد',
                    },
                ];
            }
        });

        $this->command?->info('تم تجهيز تجربة العجز محليًا.');
        $this->command?->info('Tenant #'.$tenant->id.' | Branch #'.$branch->id.' ('.$branch->name.')');
        $this->command?->info('يوم تشغيلي: '.$businessDate.' | الصور جاهزة → ادخل مباشرة خطوة التلاجة');
        $this->command?->info('افتح: /admin/closing-photo-reports/submit?closing_type=evening&business_date='.$businessDate);
        $this->command?->info('لتجربة مودال الخصم: ادخل أعداد أقل من المسجّل → احفظ → اختر موظف الكاشير.');
        $this->command?->newLine();

        foreach ($printed as $row) {
            $this->command?->line(sprintf(
                '• %s%s — مسجّل %d — config #%d',
                $row['product'],
                $row['size'] !== '' ? ' ('.$row['size'].')' : '',
                $row['in_stock'],
                $row['config_id']
            ));
            $this->command?->line('  أكواد: '.implode(', ', $row['codes']));
            $this->command?->line('  تجربة: '.$row['hint']);
            $this->command?->newLine();
        }
    }
}
