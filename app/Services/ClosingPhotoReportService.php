<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchFridgeStock;
use App\Services\FridgeStockAlertService;
use App\Models\BranchRawMaterialStock;
use App\Models\Category;
use App\Models\ClosingPhotoReportFridgeCount;
use App\Models\ClosingPhotoReportItem;
use App\Models\ClosingPhotoReportPhoto;
use App\Models\ClosingPhotoReportShortageAnswer;
use App\Models\ClosingPhotoReportSubmission;
use App\Models\ClosingShortageCustomItem;
use App\Models\ClosingShortageHiddenMaterial;
use App\Models\Employee;
use App\Models\EmployeeDiscount;
use App\Models\FridgeProductConfig;
use App\Models\FridgeUnitBarcode;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ClosingPhotoReportService
{
    /**
     * هل يجب منع من يملك صلاحية رفع صور التقفيلة من تقارير المبيعات الآن؟
     * السوبر أدمن مستثنى.
     *
     * @return array{blocked: bool, reason?: string, requirement?: array}|null
     */
    public function gateForUser(User $user): ?array
    {
        if ($user->hasRole('super admin')) {
            return null;
        }

        if (! $user->can('closing_photos.submit')) {
            return null;
        }

        $tenant = $this->tenantFor($user);
        if (! $tenant || ! $tenant->closing_photo_reports_enabled) {
            return null;
        }

        $branchId = BranchContext::id() ?: $user->branch_id;
        if (! $branchId) {
            return [
                'blocked' => true,
                'reason' => 'يجب اختيار/تحديد فرع قبل فتح تقارير المبيعات أثناء تفعيل تقارير صور التقفيلة.',
            ];
        }

        $requirement = $this->currentRequirement($tenant, (int) $branchId);
        if (! $requirement) {
            return null;
        }

        if ($requirement['is_complete']) {
            return null;
        }

        return [
            'blocked' => true,
            'reason' => $requirement['block_reason']
                ?? ('يجب إكمال '.$requirement['closing_type_label'].' ليوم '.$requirement['business_date'].' قبل فتح تقارير المبيعات.'),
            'requirement' => $requirement,
        ];
    }

    /**
     * إخفاء أرقام المبيعات في تقفيل الوردية طالما الخاصية مفعّلة ومتطلب التقفيلة الحالي غير مكتمل.
     * السوبر أدمن مستثنى.
     *
     * @return array{blocked: bool, reason?: string, requirement?: array}|null
     */
    public function shouldHideShiftSales(User $user): ?array
    {
        if ($user->hasRole('super admin')) {
            return null;
        }

        $tenant = $this->tenantFor($user);
        if (! $tenant || ! $tenant->closing_photo_reports_enabled) {
            return null;
        }

        $branchId = BranchContext::id() ?: $user->branch_id;
        if (! $branchId) {
            return [
                'blocked' => true,
                'reason' => 'يجب تحديد الفرع وإكمال التقفيلة قبل عرض المبيعات.',
            ];
        }

        $requirement = $this->currentRequirement($tenant, (int) $branchId);
        if (! $requirement || $requirement['is_complete']) {
            return null;
        }

        return [
            'blocked' => true,
            'reason' => $requirement['block_reason']
                ?? ('المبيعات مخفية حتى يتم إكمال '.$requirement['closing_type_label'].' ليوم '.$requirement['business_date'].'.'),
            'requirement' => $requirement,
        ];
    }

    /**
     * المتطلب الحالي حسب الوقت (إن وُجد).
     *
     * @return array<string, mixed>|null
     */
    public function currentRequirement(Tenant $tenant, int $branchId, ?Carbon $now = null): ?array
    {
        if (! $tenant->closing_photo_reports_enabled) {
            return null;
        }

        $now = $now ?: Carbon::now();
        $closingType = $this->resolveClosingType($tenant, $now);
        if (! $closingType) {
            return null;
        }

        $businessDate = $this->businessDateFor($now)->toDateString();
        $items = $this->activeItems($tenant->id, $closingType);

        if ($items->isEmpty()) {
            return null;
        }

        $submission = ClosingPhotoReportSubmission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('branch_id', $branchId)
            ->where('closing_type', $closingType)
            ->whereDate('business_date', $businessDate)
            ->with(['photos', 'fridgeCounts', 'shortageAnswers'])
            ->first();

        $photosByItem = collect($submission?->photos ?? [])->keyBy('item_id');
        $requiredItems = $items->where('is_required', true);
        $uploadedRequired = $requiredItems->filter(fn ($item) => $photosByItem->has($item->id))->count();
        $photosComplete = $requiredItems->isNotEmpty() && $uploadedRequired === $requiredItems->count();

        $fridgeRequired = $this->activeFridgeConfigs((int) $tenant->id)->isNotEmpty();
        $fridgeComplete = ! $fridgeRequired || ($submission?->fridge_counted_at !== null);
        $shortagesRequired = $this->shortagesRequiredFor($tenant, $closingType);
        $shortagesComplete = ! $shortagesRequired || ($submission?->shortages_completed_at !== null);
        $isComplete = $photosComplete && $fridgeComplete && $shortagesComplete;

        if ($submission) {
            $this->refreshCompletion($submission);
            if ($submission->isDirty()) {
                $submission->save();
            }
        }

        $branch = Branch::withoutGlobalScopes()->find($branchId);

        $blockReason = null;
        if (! $isComplete) {
            if (! $photosComplete) {
                $blockReason = 'يجب رفع صور '.$this->typeLabel($closingType).' ليوم '.$businessDate.' قبل فتح تقارير المبيعات.';
            } elseif (! $fridgeComplete) {
                $blockReason = 'يجب إدخال أعداد التلاجة الفعلية ليوم '.$businessDate.' قبل فتح تقارير المبيعات.';
            } else {
                $blockReason = 'يجب تحديد النواقص ليوم '.$businessDate.' قبل فتح تقارير المبيعات.';
            }
        }

        return [
            'tenant_id' => $tenant->id,
            'branch_id' => $branchId,
            'branch_name' => $branch?->name,
            'closing_type' => $closingType,
            'closing_type_label' => $this->typeLabel($closingType),
            'business_date' => $businessDate,
            'is_complete' => (bool) $isComplete,
            'photos_complete' => $photosComplete,
            'fridge_required' => $fridgeRequired,
            'fridge_complete' => $fridgeComplete,
            'shortages_required' => $shortagesRequired,
            'shortages_complete' => $shortagesComplete,
            'required_count' => $requiredItems->count(),
            'uploaded_required_count' => $uploadedRequired,
            'items_count' => $items->count(),
            'submission_id' => $submission?->id,
            'block_reason' => $blockReason,
            'window' => $this->windowMeta($tenant, $closingType),
        ];
    }

    public function resolveClosingType(Tenant $tenant, ?Carbon $now = null): ?string
    {
        $now = $now ?: Carbon::now();
        $time = $now->format('H:i:s');

        $eveningStart = $this->normalizeTime($tenant->closing_evening_starts_at, '17:00:00');
        $eveningEnd = $this->normalizeTime($tenant->closing_evening_ends_at, '23:59:59');
        $dawnStart = $this->normalizeTime($tenant->closing_dawn_starts_at, '00:00:00');
        $dawnEnd = $this->normalizeTime($tenant->closing_dawn_ends_at, '06:59:59');

        if ($this->timeInRange($time, $eveningStart, $eveningEnd)) {
            return ClosingPhotoReportItem::TYPE_EVENING;
        }

        if ($this->timeInRange($time, $dawnStart, $dawnEnd)) {
            return ClosingPhotoReportItem::TYPE_DAWN;
        }

        return null;
    }

    /**
     * يوم تشغيلي بنفس منطق تقارير المبيعات (قبل 7 ص = اليوم السابق).
     */
    public function businessDateFor(?Carbon $now = null): Carbon
    {
        $now = $now ?: Carbon::now();

        if ($now->hour < 7) {
            return $now->copy()->subDay()->startOfDay();
        }

        return $now->copy()->startOfDay();
    }

    public function activeItems(int $tenantId, string $closingType)
    {
        return ClosingPhotoReportItem::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('closing_type', $closingType)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * منتجات التلاجة النشطة (غير المؤرشفة).
     */
    public function activeFridgeConfigs(int $tenantId): Collection
    {
        return FridgeProductConfig::query()
            ->with('product:id,name,size_variants')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->where('exclude_from_closing_count', false)
            ->orderBy('id')
            ->get();
    }

    public function getOrCreateSubmission(Tenant $tenant, int $branchId, string $closingType, string $businessDate, ?int $userId = null): ClosingPhotoReportSubmission
    {
        return ClosingPhotoReportSubmission::withoutGlobalScopes()->firstOrCreate(
            [
                'branch_id' => $branchId,
                'closing_type' => $closingType,
                'business_date' => $businessDate,
            ],
            [
                'tenant_id' => $tenant->id,
                'submitted_by' => $userId,
            ]
        );
    }

    public function uploadPhoto(
        ClosingPhotoReportSubmission $submission,
        ClosingPhotoReportItem $item,
        UploadedFile $file,
        User $user
    ): ClosingPhotoReportPhoto {
        if ((int) $item->tenant_id !== (int) $submission->tenant_id) {
            throw ValidationException::withMessages(['file' => 'البند غير تابع لنفس الحساب.']);
        }

        if ($item->closing_type !== $submission->closing_type) {
            throw ValidationException::withMessages(['file' => 'البند لا يطابق نوع التقفيلة.']);
        }

        if (! $item->is_active) {
            throw ValidationException::withMessages(['file' => 'هذا البند غير مفعّل.']);
        }

        $disk = Storage::disk(ClosingPhotoReportPhoto::DISK);
        $dir = sprintf(
            'closing-reports/%d/%d/%s/%s',
            $submission->tenant_id,
            $submission->branch_id,
            $submission->business_date->format('Y-m-d'),
            $submission->closing_type
        );

        $path = $file->store($dir, [
            'disk' => ClosingPhotoReportPhoto::DISK,
            'visibility' => 'public',
        ]);

        if (! $path) {
            throw ValidationException::withMessages(['file' => 'فشل رفع الصورة إلى Spaces.']);
        }

        return DB::transaction(function () use ($submission, $item, $file, $user, $path, $disk) {
            $existing = ClosingPhotoReportPhoto::query()
                ->where('submission_id', $submission->id)
                ->where('item_id', $item->id)
                ->first();

            if ($existing?->path) {
                try {
                    $disk->delete($existing->path);
                } catch (\Throwable) {
                }
            }

            $photo = ClosingPhotoReportPhoto::query()->updateOrCreate(
                [
                    'submission_id' => $submission->id,
                    'item_id' => $item->id,
                ],
                [
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'uploaded_by' => $user->id,
                ]
            );

            if (! $submission->submitted_by) {
                $submission->submitted_by = $user->id;
            }

            $this->refreshCompletion($submission);
            $submission->save();

            return $photo;
        });
    }

    public function arePhotosComplete(ClosingPhotoReportSubmission $submission): bool
    {
        $items = $this->activeItems((int) $submission->tenant_id, $submission->closing_type);
        $required = $items->where('is_required', true);
        if ($required->isEmpty()) {
            return false;
        }

        $photos = ClosingPhotoReportPhoto::query()
            ->where('submission_id', $submission->id)
            ->pluck('item_id');

        return $required->every(fn ($item) => $photos->contains($item->id));
    }

    public function refreshCompletion(ClosingPhotoReportSubmission $submission): void
    {
        $photosComplete = $this->arePhotosComplete($submission);
        $fridgeRequired = $this->activeFridgeConfigs((int) $submission->tenant_id)->isNotEmpty();
        $fridgeComplete = ! $fridgeRequired || $submission->fridge_counted_at !== null;

        $tenant = Tenant::query()->find($submission->tenant_id);
        $shortagesRequired = $tenant
            ? $this->shortagesRequiredFor($tenant, $submission->closing_type)
            : false;
        $shortagesComplete = ! $shortagesRequired || $submission->shortages_completed_at !== null;

        $complete = $photosComplete && $fridgeComplete && $shortagesComplete;
        $submission->completed_at = $complete ? ($submission->completed_at ?: now()) : null;
    }

    /**
     * حفظ أعداد التلاجة الفعلية وتسوية المخزون المسجّل حسب الواقع.
     *
     * @param  array<int, array{config_id: int, actual_qty: float|int|string}>  $counts
     * @return array<string, mixed>
     */
    public function saveFridgeCounts(
        ClosingPhotoReportSubmission $submission,
        array $counts,
        User $user,
        ?int $shortageEmployeeId = null
    ): array {

        if (! $this->arePhotosComplete($submission)) {
            throw ValidationException::withMessages([
                'fridge' => 'يجب إكمال رفع صور التقفيلة أولاً قبل إدخال أعداد التلاجة.',
            ]);
        }

        if ($submission->fridge_counted_at) {
            throw ValidationException::withMessages([
                'fridge' => 'تم حفظ جرد التلاجة مسبقاً لهذه التقفيلة. لا يمكن إعادة الحفظ حتى لا تُخفى فروقات العجز/الزيادة.',
            ]);
        }

        $configs = $this->activeFridgeConfigs((int) $submission->tenant_id);
        if ($configs->isEmpty()) {
            throw ValidationException::withMessages([
                'fridge' => 'لا توجد منتجات تلاجة نشطة لإدخال أعدادها.',
            ]);
        }

        $byConfigId = collect($counts)->keyBy(fn ($row) => (int) ($row['config_id'] ?? 0));
        foreach ($configs as $config) {
            if (! $byConfigId->has($config->id)) {
                throw ValidationException::withMessages([
                    'fridge' => 'يجب إدخال العدد الفعلي لكل منتجات التلاجة النشطة.',
                ]);
            }
            if (! is_numeric($byConfigId[$config->id]['actual_qty'] ?? null)) {
                throw ValidationException::withMessages([
                    'counts' => 'أدخل عدداً صالحاً لكل منتج.',
                ]);
            }
        }

        $tenant = Tenant::query()->find($submission->tenant_id);
        $barcodeService = app(FridgeUnitBarcodeService::class);

        return DB::transaction(function () use ($submission, $configs, $byConfigId, $user, $tenant, $barcodeService, $shortageEmployeeId) {
            $stocks = BranchFridgeStock::query()
                ->where('branch_id', $submission->branch_id)
                ->get()
                ->keyBy(fn (BranchFridgeStock $s) => $s->product_id.'|'.($s->size ?? ''));

            $inStockByConfig = FridgeUnitBarcode::query()
                ->where('branch_id', $submission->branch_id)
                ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                ->whereIn('fridge_product_config_id', $configs->pluck('id'))
                ->orderBy('coded_at')
                ->orderBy('id')
                ->get()
                ->groupBy('fridge_product_config_id');

            $saved = [];

            foreach ($configs as $config) {
                $key = $config->product_id.'|'.($config->size ?? '');
                $requiresBarcode = $barcodeService->configRequiresUnitBarcode($config, $tenant);
                $inStockUnits = $inStockByConfig->get($config->id, collect());
                $systemQty = $requiresBarcode
                    ? (float) $inStockUnits->count()
                    : (float) ($stocks->get($key)?->quantity ?? 0);
                $actualQty = (float) $byConfigId[$config->id]['actual_qty'];
                $diffQty = round($actualQty - $systemQty, 4);
                $unitPrice = $this->unitPriceForProduct($config->product, $config->size ?? '');
                $diffValue = round($diffQty * $unitPrice, 2);

                $presentCodes = [];
                $missingCodes = [];
                $missingUnits = collect();

                if ($requiresBarcode && $diffQty < -0.0001) {
                    $need = (int) round($actualQty);
                    if ($need < 0) {
                        throw ValidationException::withMessages([
                            'counts' => 'العدد الفعلي لا يمكن أن يكون سالبًا.',
                        ]);
                    }

                    // عجز كامل (الفعلي = 0): كل الوحدات عجز — بدون طلب أكواد موجود
                    if ($need === 0) {
                        $presentCodes = [];
                        $missingUnits = $inStockUnits;
                        $missingCodes = $this->codesForMissingUnits($missingUnits, $barcodeService);
                    } else {
                        $rawCodes = $byConfigId[$config->id]['present_unit_codes'] ?? [];
                        if (! is_array($rawCodes)) {
                            throw ValidationException::withMessages([
                                'fridge' => 'عند العجز أدخل الأكواد القصيرة (4 أرقام) للوحدات الموجودة فعليًا لمنتج «'
                                    .($config->product?->name ?? '#'.$config->id).'».',
                            ]);
                        }

                        // التقفيلة على الجوال: أكواد قصيرة 4 أرقام فقط (من الاستيكر)
                        $presentCodes = collect($rawCodes)
                            ->map(fn ($c) => $barcodeService->normalizeShortCode($c))
                            ->filter()
                            ->unique()
                            ->values()
                            ->all();

                        if (count($presentCodes) !== $need) {
                            throw ValidationException::withMessages([
                                'fridge' => '«'.($config->product?->name ?? 'منتج').'»: أدخل بالضبط '
                                    .$need.' كود قصير (4 أرقام) للموجود (أدخلت '.count($presentCodes).').',
                            ]);
                        }

                        $stockByShort = $inStockUnits
                            ->filter(fn (FridgeUnitBarcode $u) => (bool) $barcodeService->normalizeShortCode($u->short_code))
                            ->keyBy(fn (FridgeUnitBarcode $u) => $barcodeService->normalizeShortCode($u->short_code));

                        foreach ($presentCodes as $code) {
                            if (! $stockByShort->has($code)) {
                                throw ValidationException::withMessages([
                                    'fridge' => 'الكود القصير «'.$code.'» غير موجود ضمن وحدات «'
                                        .($config->product?->name ?? '').'» المتبقية في التلاجة.',
                                ]);
                            }
                        }

                        $missingUnits = $inStockUnits->filter(function (FridgeUnitBarcode $u) use ($presentCodes, $barcodeService) {
                            $short = $barcodeService->normalizeShortCode($u->short_code);

                            return ! $short || ! in_array($short, $presentCodes, true);
                        });
                        $missingCodes = $this->codesForMissingUnits($missingUnits, $barcodeService);
                    }

                    foreach ($missingUnits as $unit) {
                        $unit->status = FridgeUnitBarcode::STATUS_SHORTAGE;
                        $unit->shortage_at = now();
                        $unit->shortage_by = $user->id;
                        $unit->shortage_note = $need === 0
                            ? 'عجز تقفيلة كامل — العدد الفعلي صفر'
                            : 'عجز تقفيلة — لم يُدخل الكود القصير ضمن الموجود فعليًا';
                        $unit->shortage_submission_id = $submission->id;
                        $unit->save();
                    }
                }

                $row = ClosingPhotoReportFridgeCount::query()->updateOrCreate(
                    [
                        'submission_id' => $submission->id,
                        'fridge_product_config_id' => $config->id,
                    ],
                    [
                        'product_id' => $config->product_id,
                        'size' => $config->size ?? '',
                        'product_name' => $config->product?->name,
                        'system_qty' => $systemQty,
                        'actual_qty' => $actualQty,
                        'diff_qty' => $diffQty,
                        'present_unit_codes' => $presentCodes ?: null,
                        'missing_unit_codes' => $missingCodes ?: null,
                    ]
                );

                $remainingQty = $requiresBarcode
                    ? (float) FridgeUnitBarcode::query()
                        ->where('branch_id', $submission->branch_id)
                        ->where('fridge_product_config_id', $config->id)
                        ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                        ->count()
                    : $actualQty;

                BranchFridgeStock::query()->updateOrCreate(
                    [
                        'branch_id' => $submission->branch_id,
                        'product_id' => $config->product_id,
                        'size' => $config->size ?? '',
                    ],
                    [
                        'tenant_id' => $submission->tenant_id,
                        'quantity' => $remainingQty,
                    ]
                );

                app(FridgeStockAlertService::class)->scheduleProductCheck(
                    (int) $submission->tenant_id,
                    (int) $submission->branch_id,
                    (int) $config->product_id,
                    (string) ($config->size ?? '')
                );

                $saved[] = [
                    'id' => $row->id,
                    'config_id' => $config->id,
                    'product_id' => $config->product_id,
                    'product_name' => $config->product?->name ?? $row->product_name,
                    'size' => $config->size ?? '',
                    'system_qty' => $systemQty,
                    'actual_qty' => $actualQty,
                    'diff_qty' => $diffQty,
                    'unit_price' => $unitPrice,
                    'diff_value' => $diffValue,
                    'present_unit_codes' => $presentCodes ?: [],
                    'missing_unit_codes' => $missingCodes,
                    'missing_units' => $this->formatMissingUnits($missingUnits, $barcodeService),
                ];
            }

            ClosingPhotoReportFridgeCount::query()
                ->where('submission_id', $submission->id)
                ->whereNotIn('fridge_product_config_id', $configs->pluck('id'))
                ->delete();

            $summary = $this->buildFridgeSummaryFromRows(collect($saved));
            $shortageAmount = (float) ($summary['shortage_value_total'] ?? 0);
            $hasShortage = $shortageAmount >= 0.01
                || collect($summary['shortage_items'] ?? [])->isNotEmpty();

            $discountInfo = null;
            if ($hasShortage) {
                if (! $shortageEmployeeId) {
                    throw ValidationException::withMessages([
                        'shortage_employee_id' => 'يوجد عجز في التلاجة — يجب اختيار موظف الكاشير المسؤول عن الوردية.',
                    ]);
                }

                $discountInfo = $this->applyFridgeShortageDiscount(
                    $submission,
                    $shortageEmployeeId,
                    $shortageAmount,
                    $summary,
                    $user
                );
            }

            if (! $submission->submitted_by) {
                $submission->submitted_by = $user->id;
            }

            $submission->fridge_counted_at = now();
            $this->refreshCompletion($submission);
            $submission->save();

            return [
                'counts' => $saved,
                'summary' => $summary,
                'fridge_counted_at' => optional($submission->fridge_counted_at)?->toDateTimeString(),
                'shortage_discount' => $discountInfo,
            ];
        });
    }

    /**
     * كل موظفي الفرع النشطين — لاختيار المسؤول عن عجز التقفيلة.
     *
     * @return list<array{id: int, name: string, position: ?string}>
     */
    public function shiftEmployeesForClosing(int $branchId, string $businessDate): array
    {
        return Employee::query()
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'position'])
            ->map(fn (Employee $e) => [
                'id' => (int) $e->id,
                'name' => $e->name,
                'position' => $e->position,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array{employee_id: int, employee_name: string, amount: float, discount_id: ?int, is_pending: bool, message: string}
     */
    private function applyFridgeShortageDiscount(
        ClosingPhotoReportSubmission $submission,
        int $employeeId,
        float $shortageAmount,
        array $summary,
        User $user
    ): array {
        $employee = Employee::query()
            ->where('branch_id', $submission->branch_id)
            ->where('is_active', true)
            ->find($employeeId);

        if (! $employee) {
            throw ValidationException::withMessages([
                'shortage_employee_id' => 'الموظف المختار غير صالح لهذه الوردية/الفرع.',
            ]);
        }

        $businessDate = optional($submission->business_date)?->toDateString()
            ?: now()->toDateString();

        $closingLabel = $this->typeLabel($submission->closing_type);
        $shortageQty = (float) ($summary['shortage_total'] ?? 0);
        $reason = sprintf(
            'عجز جرد التلاجة — تقفيلة %s بتاريخ %s (كمية العجز: %s)',
            $closingLabel,
            $businessDate,
            rtrim(rtrim(number_format($shortageQty, 4, '.', ''), '0'), '.')
        );

        $amount = round(max(0, $shortageAmount), 2);
        $discount = null;
        $isPending = false;

        if ($amount >= 0.01) {
            $discountDate = $businessDate;
            if ($employee->isHourlySalary()) {
                $hasAttendance = $employee->getAttendanceRecordsForBusinessDayAnchor($businessDate)->isNotEmpty();
                if (! $hasAttendance) {
                    $discountDate = null;
                    $isPending = true;
                }
            }

            $discount = EmployeeDiscount::create([
                'employee_id' => $employee->id,
                'discount_date' => $discountDate,
                'amount' => $amount,
                'reason' => $reason,
                'source' => EmployeeDiscount::SOURCE_FRIDGE_SHORTAGE,
                'created_by' => $user->id,
                'tenant_id' => $submission->tenant_id,
            ]);
        }

        $submission->fridge_shortage_employee_id = $employee->id;
        $submission->fridge_shortage_discount_id = $discount?->id;
        $submission->fridge_shortage_amount = $amount > 0 ? $amount : null;

        if ($amount < 0.01) {
            $message = 'تم تسجيل المسؤول عن العجز (قيمة العجز صفر — لم يُنشأ خصم مالي).';
        } elseif ($isPending) {
            $message = sprintf(
                'تم تسجيل عجز بقيمة %.2f جنيه كخصم معلّق على الموظف «%s». سيُطبَّق مع أول حضور.',
                $amount,
                $employee->name
            );
        } else {
            $message = sprintf(
                'تم خصم %.2f جنيه تلقائيًا من الموظف «%s» بسبب عجز التلاجة.',
                $amount,
                $employee->name
            );
        }

        return [
            'employee_id' => (int) $employee->id,
            'employee_name' => $employee->name,
            'amount' => $amount,
            'discount_id' => $discount?->id,
            'is_pending' => $isPending,
            'message' => $message,
        ];
    }

    public function formPayload(Tenant $tenant, int $branchId, string $closingType, string $businessDate): array
    {
        $items = $this->activeItems($tenant->id, $closingType);
        $submission = ClosingPhotoReportSubmission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('branch_id', $branchId)
            ->where('closing_type', $closingType)
            ->whereDate('business_date', $businessDate)
            ->with(['photos.item', 'fridgeCounts.product:id,name,size_variants', 'shortageAnswers'])
            ->first();

        $photosByItem = collect($submission?->photos ?? [])->keyBy('item_id');
        $fridge = $this->fridgePayload($tenant, $branchId, $submission);
        $shortages = $this->shortagesPayload($tenant, $closingType, $submission);
        $shiftEmployees = $this->shiftEmployeesForClosing($branchId, $businessDate);

        $photosComplete = $submission ? $this->arePhotosComplete($submission) : false;

        return [
            'submission' => $submission ? [
                'id' => $submission->id,
                'completed_at' => optional($submission->completed_at)?->toDateTimeString(),
                'fridge_counted_at' => optional($submission->fridge_counted_at)?->toDateTimeString(),
                'fridge_shortage_employee_id' => $submission->fridge_shortage_employee_id,
                'fridge_shortage_amount' => $submission->fridge_shortage_amount !== null
                    ? (float) $submission->fridge_shortage_amount
                    : null,
                'shortages_completed_at' => optional($submission->shortages_completed_at)?->toDateTimeString(),
                'is_complete' => $submission->isComplete(),
                'photos_complete' => $photosComplete,
            ] : null,
            'shift_employees' => $shiftEmployees,
            'items' => $items->map(function (ClosingPhotoReportItem $item) use ($photosByItem) {
                $photo = $photosByItem->get($item->id);

                return [
                    'id' => $item->id,
                    'title' => $item->title,
                    'description' => $item->description,
                    'is_required' => $item->is_required,
                    'sort_order' => $item->sort_order,
                    'photo' => $photo ? [
                        'id' => $photo->id,
                        'url' => $photo->url,
                        'original_name' => $photo->original_name,
                        'uploaded_at' => optional($photo->updated_at)?->toDateTimeString(),
                    ] : null,
                ];
            })->values()->all(),
            'fridge' => $fridge,
            'shortages' => $shortages,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fridgePayload(Tenant $tenant, int $branchId, ?ClosingPhotoReportSubmission $submission): array
    {
        $configs = $this->activeFridgeConfigs((int) $tenant->id);
        $barcodeService = app(FridgeUnitBarcodeService::class);
        $stocks = BranchFridgeStock::query()
            ->where('branch_id', $branchId)
            ->get()
            ->keyBy(fn (BranchFridgeStock $s) => $s->product_id.'|'.($s->size ?? ''));

        $inStockUnits = FridgeUnitBarcode::query()
            ->where('branch_id', $branchId)
            ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
            ->whereIn('fridge_product_config_id', $configs->pluck('id'))
            ->get(['fridge_product_config_id', 'short_code']);

        $unitCounts = $inStockUnits
            ->groupBy('fridge_product_config_id')
            ->map->count();

        $shortCodesByConfig = $inStockUnits
            ->groupBy('fridge_product_config_id')
            ->map(function ($units) use ($barcodeService) {
                return $units
                    ->map(fn (FridgeUnitBarcode $u) => $barcodeService->normalizeShortCode($u->short_code))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
            });

        $savedByConfig = collect($submission?->fridgeCounts ?? [])->keyBy('fridge_product_config_id');

        $products = $configs->map(function (FridgeProductConfig $config) use ($stocks, $savedByConfig, $unitCounts, $shortCodesByConfig, $barcodeService, $tenant) {
            $key = $config->product_id.'|'.($config->size ?? '');
            $requiresBarcode = $barcodeService->configRequiresUnitBarcode($config, $tenant);
            $registered = $requiresBarcode
                ? (float) ($unitCounts[$config->id] ?? 0)
                : (float) ($stocks->get($key)?->quantity ?? 0);
            $saved = $savedByConfig->get($config->id);

            $unitPrice = $this->unitPriceForProduct($config->product, $config->size ?? '');

            return [
                'config_id' => $config->id,
                'product_id' => $config->product_id,
                'product_name' => $config->product?->name ?? '—',
                'size' => $config->size ?? '',
                'registered_qty' => $registered,
                'unit_price' => $unitPrice,
                'require_unit_barcode' => $requiresBarcode,
                'available_short_codes' => $requiresBarcode
                    ? array_values($shortCodesByConfig->get($config->id) ?? [])
                    : [],
                'exclude_from_closing_count' => (bool) $config->exclude_from_closing_count,
                'actual_qty' => $saved ? (float) $saved->actual_qty : null,
                'system_qty_at_count' => $saved ? (float) $saved->system_qty : null,
                'diff_qty' => $saved ? (float) $saved->diff_qty : null,
                'missing_unit_codes' => $saved?->missing_unit_codes ?? [],
                'present_unit_codes' => $saved?->present_unit_codes ?? [],
                'missing_units' => [],
            ];
        })->values()->all();

        $summary = null;
        if ($submission?->fridge_counted_at && $savedByConfig->isNotEmpty()) {
            $missingUnitsByKey = $this->missingUnitsByProductSize((int) $submission->id);
            $summary = $this->buildFridgeSummaryFromRows(
                $savedByConfig->map(function ($row) use ($missingUnitsByKey) {
                    $product = $row->product ?? Product::query()->find($row->product_id);
                    $unitPrice = $this->unitPriceForProduct($product, $row->size ?? '');
                    $diffQty = (float) $row->diff_qty;
                    $key = ((int) $row->product_id).'|'.((string) ($row->size ?? ''));
                    $missingUnits = $missingUnitsByKey[$key] ?? $this->unitsFromStoredCodes($row->missing_unit_codes ?? []);

                    return [
                        'config_id' => $row->fridge_product_config_id,
                        'product_name' => $row->product_name ?: ($product?->name ?? '—'),
                        'size' => $row->size,
                        'system_qty' => (float) $row->system_qty,
                        'actual_qty' => (float) $row->actual_qty,
                        'diff_qty' => $diffQty,
                        'unit_price' => $unitPrice,
                        'diff_value' => round($diffQty * $unitPrice, 2),
                        'missing_unit_codes' => $row->missing_unit_codes ?? [],
                        'present_unit_codes' => $row->present_unit_codes ?? [],
                        'missing_units' => $missingUnits,
                    ];
                })
            );
        }

        return [
            'required' => $configs->isNotEmpty(),
            'counted' => $submission?->fridge_counted_at !== null,
            'counted_at' => optional($submission?->fridge_counted_at)?->toDateTimeString(),
            'products' => $products,
            'summary' => $summary,
        ];
    }

    /**
     * ملخص جرد التلاجة لعرضه في تقرير المبيعات (حسب إعداد المستأجر).
     *
     * @param  array<int, int>|null  $branchIds
     * @return list<array<string, mixed>>
     */
    public function salesReportFridgeClosings(
        Tenant $tenant,
        string $dateFrom,
        ?string $dateTo = null,
        ?array $branchIds = null,
    ): array {
        if (! $tenant->closing_fridge_show_in_sales_report) {
            return [];
        }

        if ($this->activeFridgeConfigs((int) $tenant->id)->isEmpty()) {
            return [];
        }

        $start = Carbon::parse($dateFrom)->startOfDay();
        $end = Carbon::parse($dateTo ?: $dateFrom)->startOfDay();
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }

        $dates = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        $branchesQuery = Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('name');

        if ($branchIds !== null) {
            $branchesQuery->whereIn('id', array_values(array_filter($branchIds)));
        }

        $branches = $branchesQuery->get(['id', 'name']);
        if ($branches->isEmpty() || $dates === []) {
            return [];
        }

        $types = [
            ClosingPhotoReportItem::TYPE_EVENING,
            ClosingPhotoReportItem::TYPE_DAWN,
        ];

        $submissions = ClosingPhotoReportSubmission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereIn('branch_id', $branches->pluck('id'))
            ->whereIn('closing_type', $types)
            ->whereBetween('business_date', [$dates[0], $dates[count($dates) - 1]])
            ->with(['fridgeCounts.product:id,name,size_variants'])
            ->get()
            ->keyBy(fn (ClosingPhotoReportSubmission $s) => $s->branch_id.'|'.$s->closing_type.'|'.optional($s->business_date)->toDateString());

        $includeEmptySlots = count($dates) === 1;
        $rows = [];

        foreach ($branches as $branch) {
            foreach ($dates as $date) {
                foreach ($types as $type) {
                    $submission = $submissions->get($branch->id.'|'.$type.'|'.$date);
                    if (! $includeEmptySlots && ! $submission) {
                        continue;
                    }

                    $counted = $submission?->fridge_counted_at !== null;
                    $summary = null;
                    if ($counted && $submission) {
                        $missingUnitsByKey = $this->missingUnitsByProductSize((int) $submission->id);
                        $summary = $this->buildFridgeSummaryFromRows(
                            $submission->fridgeCounts->map(function ($row) use ($missingUnitsByKey) {
                                $unitPrice = $this->unitPriceForProduct($row->product, $row->size ?? '');
                                $diffQty = (float) $row->diff_qty;
                                $key = ((int) $row->product_id).'|'.((string) ($row->size ?? ''));
                                $missingUnits = $missingUnitsByKey[$key]
                                    ?? $this->unitsFromStoredCodes($row->missing_unit_codes ?? []);

                                return [
                                    'config_id' => $row->fridge_product_config_id,
                                    'product_name' => $row->product_name ?: ($row->product?->name ?? '—'),
                                    'size' => $row->size,
                                    'system_qty' => (float) $row->system_qty,
                                    'actual_qty' => (float) $row->actual_qty,
                                    'diff_qty' => $diffQty,
                                    'unit_price' => $unitPrice,
                                    'diff_value' => round($diffQty * $unitPrice, 2),
                                    'missing_unit_codes' => $row->missing_unit_codes ?? [],
                                    'present_unit_codes' => $row->present_unit_codes ?? [],
                                    'missing_units' => $missingUnits,
                                ];
                            })
                        );
                    }

                    $rows[] = [
                        'branch_id' => $branch->id,
                        'branch_name' => $branch->name,
                        'business_date' => $date,
                        'closing_type' => $type,
                        'closing_type_label' => $this->typeLabel($type),
                        'counted' => $counted,
                        'counted_at' => optional($submission?->fridge_counted_at)?->toDateTimeString(),
                        'summary' => $summary,
                    ];
                }
            }
        }

        return $rows;
    }

    private function unitPriceForProduct(?Product $product, string $size): float
    {
        $variants = collect($product?->size_variants ?? []);
        if ($variants->isEmpty()) {
            return 0.0;
        }

        if ($size !== '') {
            $variant = $variants->firstWhere('size', $size);

            return (float) ($variant['price'] ?? 0);
        }

        return (float) ($variants->first()['price'] ?? 0);
    }

    /**
     * @param  Collection<int, FridgeUnitBarcode>  $units
     * @return list<string>
     */
    private function codesForMissingUnits(Collection $units, FridgeUnitBarcodeService $barcodeService): array
    {
        return $units
            ->map(fn (FridgeUnitBarcode $u) => $barcodeService->normalizeShortCode($u->short_code) ?: $u->unit_code)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, FridgeUnitBarcode>  $units
     * @return list<array{unit_code: string, short_code: string|null}>
     */
    private function formatMissingUnits(Collection $units, FridgeUnitBarcodeService $barcodeService): array
    {
        return $units->map(function (FridgeUnitBarcode $u) use ($barcodeService) {
            return [
                'unit_code' => (string) $u->unit_code,
                'short_code' => $barcodeService->normalizeShortCode($u->short_code),
            ];
        })->values()->all();
    }

    /**
     * وحدات العجز المرتبطة بتقفيلة، مجمّعة بمفتاح product_id|size.
     *
     * @return array<string, list<array{unit_code: string, short_code: string|null}>>
     */
    private function missingUnitsByProductSize(int $submissionId): array
    {
        if ($submissionId < 1) {
            return [];
        }

        $barcodeService = app(FridgeUnitBarcodeService::class);

        return FridgeUnitBarcode::query()
            ->where('shortage_submission_id', $submissionId)
            ->orderBy('id')
            ->get(['unit_code', 'short_code', 'product_id', 'size'])
            ->groupBy(fn (FridgeUnitBarcode $u) => ((int) $u->product_id).'|'.((string) ($u->size ?? '')))
            ->map(fn (Collection $group) => $this->formatMissingUnits($group, $barcodeService))
            ->all();
    }

    /**
     * fallback للبيانات القديمة المخزّنة كأكواد قصيرة فقط.
     *
     * @param  array<int, mixed>  $codes
     * @return list<array{unit_code: string|null, short_code: string|null}>
     */
    private function unitsFromStoredCodes(array $codes): array
    {
        $barcodeService = app(FridgeUnitBarcodeService::class);

        return collect($codes)
            ->filter(fn ($code) => filled($code))
            ->map(function ($code) use ($barcodeService) {
                $raw = trim((string) $code);
                $short = $barcodeService->normalizeShortCode($raw);
                $isUnitCode = str_starts_with(strtoupper($raw), 'FU');

                return [
                    'unit_code' => $isUnitCode ? strtoupper($raw) : null,
                    'short_code' => $short ?: ($isUnitCode ? null : $raw),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function buildFridgeSummaryFromRows(Collection $rows): array
    {
        $surplusQty = 0.0;
        $shortageQty = 0.0;
        $surplusValue = 0.0;
        $shortageValue = 0.0;
        $surplusItems = [];
        $shortageItems = [];

        foreach ($rows as $row) {
            $diffQty = (float) ($row['diff_qty'] ?? 0);
            $unitPrice = (float) ($row['unit_price'] ?? 0);
            $diffValue = array_key_exists('diff_value', $row)
                ? (float) $row['diff_value']
                : round($diffQty * $unitPrice, 2);

            $missingUnits = array_values($row['missing_units'] ?? []);
            if ($missingUnits === [] && ! empty($row['missing_unit_codes'])) {
                $missingUnits = $this->unitsFromStoredCodes($row['missing_unit_codes']);
            }

            $item = [
                'config_id' => $row['config_id'] ?? null,
                'product_name' => $row['product_name'] ?? '—',
                'size' => $row['size'] ?? '',
                'system_qty' => (float) ($row['system_qty'] ?? 0),
                'actual_qty' => (float) ($row['actual_qty'] ?? 0),
                'diff_qty' => $diffQty,
                'unit_price' => $unitPrice,
                'diff_value' => $diffValue,
                'missing_unit_codes' => array_values($row['missing_unit_codes'] ?? []),
                'present_unit_codes' => array_values($row['present_unit_codes'] ?? []),
                'missing_units' => $missingUnits,
            ];

            if ($diffQty > 0.0001) {
                $surplusQty += $diffQty;
                $surplusValue += $diffValue;
                $surplusItems[] = $item;
            } elseif ($diffQty < -0.0001) {
                $shortageQty += abs($diffQty);
                $shortageValue += abs($diffValue);
                $shortageItems[] = $item;
            }
        }

        usort($surplusItems, fn ($a, $b) => abs($b['diff_value']) <=> abs($a['diff_value']));
        usort($shortageItems, fn ($a, $b) => abs($b['diff_value']) <=> abs($a['diff_value']));

        return [
            'surplus_total' => round($surplusQty, 4),
            'shortage_total' => round($shortageQty, 4),
            'surplus_value_total' => round($surplusValue, 2),
            'shortage_value_total' => round($shortageValue, 2),
            'net_value' => round($surplusValue - $shortageValue, 2),
            'matched_count' => $rows->filter(fn ($r) => abs((float) ($r['diff_qty'] ?? 0)) <= 0.0001)->count(),
            'variance_count' => count($surplusItems) + count($shortageItems),
            'surplus_items' => $surplusItems,
            'shortage_items' => $shortageItems,
        ];
    }

    public function shortagesRequiredFor(Tenant $tenant, string $closingType): bool
    {
        if (! $tenant->closing_shortages_enabled) {
            return false;
        }

        $types = collect($tenant->closing_shortages_types ?? [])
            ->filter(fn ($type) => in_array($type, [
                ClosingPhotoReportItem::TYPE_EVENING,
                ClosingPhotoReportItem::TYPE_DAWN,
            ], true))
            ->values()
            ->all();

        if (! in_array($closingType, $types, true)) {
            return false;
        }

        return count($this->visibleShortageItems($tenant)) > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function visibleShortageItems(Tenant $tenant): array
    {
        $hiddenIds = ClosingShortageHiddenMaterial::query()
            ->where('tenant_id', $tenant->id)
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $materials = Product::query()
            ->where('type', 'raw')
            ->with('category:id,name')
            ->when($hiddenIds !== [], fn ($q) => $q->whereNotIn('id', $hiddenIds))
            ->orderBy('name')
            ->get(['id', 'name', 'category_id']);

        $items = $materials->map(fn (Product $product) => [
            'key' => 'raw:'.$product->id,
            'source' => ClosingPhotoReportShortageAnswer::SOURCE_RAW,
            'product_id' => $product->id,
            'custom_item_id' => null,
            'title' => $product->name,
            'category_name' => $product->category?->name ?: 'بدون فئة',
        ])->values();

        $custom = ClosingShortageCustomItem::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($custom as $row) {
            $items->push([
                'key' => 'custom:'.$row->id,
                'source' => ClosingPhotoReportShortageAnswer::SOURCE_CUSTOM,
                'product_id' => null,
                'custom_item_id' => $row->id,
                'title' => $row->title,
                'category_name' => $row->category_label ?: 'بنود مخصصة',
            ]);
        }

        return $items
            ->sortBy(fn ($item) => [$item['category_name'], $item['title']])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function shortagesPayload(Tenant $tenant, string $closingType, ?ClosingPhotoReportSubmission $submission): array
    {
        $required = $this->shortagesRequiredFor($tenant, $closingType);
        $items = $required ? $this->visibleShortageItems($tenant) : [];
        $answers = collect($submission?->shortageAnswers ?? []);

        $answerMap = [];
        foreach ($answers as $answer) {
            if ($answer->source === ClosingPhotoReportShortageAnswer::SOURCE_RAW && $answer->product_id) {
                $answerMap['raw:'.$answer->product_id] = $answer->status;
            } elseif ($answer->source === ClosingPhotoReportShortageAnswer::SOURCE_CUSTOM && $answer->custom_item_id) {
                $answerMap['custom:'.$answer->custom_item_id] = $answer->status;
            }
        }

        $payloadItems = collect($items)->map(function (array $item) use ($answerMap) {
            return [
                ...$item,
                'status' => $answerMap[$item['key']] ?? null,
            ];
        })->values()->all();

        $groups = collect($payloadItems)
            ->groupBy('category_name')
            ->map(fn (Collection $rows, string $category) => [
                'category' => $category,
                'items' => $rows->values()->all(),
            ])
            ->values()
            ->all();

        return [
            'required' => $required,
            'completed' => $submission?->shortages_completed_at !== null,
            'completed_at' => optional($submission?->shortages_completed_at)?->toDateTimeString(),
            'items' => $payloadItems,
            'groups' => $groups,
            'total_count' => count($payloadItems),
            'answered_count' => collect($payloadItems)->filter(fn ($item) => $item['status'] !== null)->count(),
            'needed_count' => collect($payloadItems)->filter(fn ($item) => $item['status'] === ClosingPhotoReportShortageAnswer::STATUS_NEEDED)->count(),
        ];
    }

    /**
     * @param  array<int, array{source: string, product_id?: int|null, custom_item_id?: int|null, status: string}>  $answers
     * @return array<string, mixed>
     */
    public function saveShortageAnswers(ClosingPhotoReportSubmission $submission, array $answers, User $user): array
    {
        $tenant = Tenant::query()->findOrFail($submission->tenant_id);

        if (! $this->arePhotosComplete($submission)) {
            throw ValidationException::withMessages([
                'shortages' => 'يجب إكمال رفع صور التقفيلة أولاً قبل تحديد النواقص.',
            ]);
        }

        $fridgeRequired = $this->activeFridgeConfigs((int) $tenant->id)->isNotEmpty();
        if ($fridgeRequired && ! $submission->fridge_counted_at) {
            throw ValidationException::withMessages([
                'shortages' => 'يجب إدخال أعداد التلاجة أولاً قبل تحديد النواقص.',
            ]);
        }

        if (! $this->shortagesRequiredFor($tenant, $submission->closing_type)) {
            throw ValidationException::withMessages([
                'shortages' => 'خاصية النواقص غير مفعّلة لهذا النوع من التقفيلة.',
            ]);
        }

        if ($submission->shortages_completed_at) {
            throw ValidationException::withMessages([
                'shortages' => 'تم حفظ النواقص مسبقاً لهذه التقفيلة.',
            ]);
        }

        $visible = collect($this->visibleShortageItems($tenant))->keyBy('key');
        if ($visible->isEmpty()) {
            throw ValidationException::withMessages([
                'shortages' => 'لا توجد بنود نواقص لإدخالها.',
            ]);
        }

        $incoming = collect($answers)->mapWithKeys(function (array $row) {
            $source = $row['source'] ?? '';
            $status = $row['status'] ?? '';
            if (! in_array($status, [
                ClosingPhotoReportShortageAnswer::STATUS_NEEDED,
                ClosingPhotoReportShortageAnswer::STATUS_NOT_NEEDED,
            ], true)) {
                return [];
            }

            if ($source === ClosingPhotoReportShortageAnswer::SOURCE_RAW) {
                $productId = (int) ($row['product_id'] ?? 0);
                if ($productId <= 0) {
                    return [];
                }

                return ['raw:'.$productId => [
                    'source' => $source,
                    'product_id' => $productId,
                    'custom_item_id' => null,
                    'status' => $status,
                ]];
            }

            if ($source === ClosingPhotoReportShortageAnswer::SOURCE_CUSTOM) {
                $customId = (int) ($row['custom_item_id'] ?? 0);
                if ($customId <= 0) {
                    return [];
                }

                return ['custom:'.$customId => [
                    'source' => $source,
                    'product_id' => null,
                    'custom_item_id' => $customId,
                    'status' => $status,
                ]];
            }

            return [];
        });

        foreach ($visible as $key => $item) {
            if (! $incoming->has($key)) {
                throw ValidationException::withMessages([
                    'shortages' => 'يجب تحديد «محتاج» أو «مش محتاج» لكل البنود.',
                ]);
            }
        }

        return DB::transaction(function () use ($submission, $visible, $incoming, $user, $tenant) {
            ClosingPhotoReportShortageAnswer::query()
                ->where('submission_id', $submission->id)
                ->delete();

            foreach ($visible as $key => $item) {
                $answer = $incoming->get($key);
                ClosingPhotoReportShortageAnswer::query()->create([
                    'submission_id' => $submission->id,
                    'source' => $item['source'],
                    'product_id' => $item['product_id'],
                    'custom_item_id' => $item['custom_item_id'],
                    'title_snapshot' => $item['title'],
                    'category_name' => $item['category_name'],
                    'status' => $answer['status'],
                ]);
            }

            if (! $submission->submitted_by) {
                $submission->submitted_by = $user->id;
            }

            $submission->shortages_completed_at = now();
            $this->refreshCompletion($submission);
            $submission->save();

            return $this->shortagesPayload($tenant, $submission->closing_type, $submission->fresh('shortageAnswers'));
        });
    }

    /**
     * بيانات إعدادات النواقص لشاشة الإعدادات.
     *
     * @return array<string, mixed>
     */
    public function shortagesSettingsPayload(Tenant $tenant): array
    {
        $hiddenIds = ClosingShortageHiddenMaterial::query()
            ->where('tenant_id', $tenant->id)
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $materials = Product::query()
            ->where('type', 'raw')
            ->with('category:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'category_id'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'category_id' => $product->category_id,
                'category_name' => $product->category?->name ?: 'بدون فئة',
                'hidden' => in_array((int) $product->id, $hiddenIds, true),
            ])
            ->values()
            ->all();

        $customItems = ClosingShortageCustomItem::query()
            ->where('tenant_id', $tenant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ClosingShortageCustomItem $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'category_label' => $item->category_label,
                'sort_order' => $item->sort_order,
                'is_active' => (bool) $item->is_active,
            ])
            ->values()
            ->all();

        $categories = Category::forRawMaterials()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
            ])
            ->values()
            ->all();

        return [
            'enabled' => (bool) $tenant->closing_shortages_enabled,
            'types' => collect($tenant->closing_shortages_types ?? [])->values()->all(),
            'hidden_product_ids' => $hiddenIds,
            'materials' => $materials,
            'custom_items' => $customItems,
            'categories' => $categories,
        ];
    }

    /**
     * تقرير النواقص عبر الفروع ليوم تشغيلي.
     *
     * @return array<string, mixed>
     */
    public function shortagesReport(Tenant $tenant, ?string $businessDate = null, string $status = ClosingPhotoReportShortageAnswer::STATUS_NEEDED): array
    {
        $status = in_array($status, [
            ClosingPhotoReportShortageAnswer::STATUS_NEEDED,
            ClosingPhotoReportShortageAnswer::STATUS_NOT_NEEDED,
        ], true)
            ? $status
            : ClosingPhotoReportShortageAnswer::STATUS_NEEDED;

        $latestDate = ClosingPhotoReportSubmission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('shortages_completed_at')
            ->max('business_date');

        $date = $businessDate
            ?: ($latestDate ? Carbon::parse($latestDate)->toDateString() : $this->businessDateFor()->toDateString());

        $submissions = ClosingPhotoReportSubmission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereDate('business_date', $date)
            ->whereNotNull('shortages_completed_at')
            ->with([
                'branch:id,name',
                'shortageAnswers' => fn ($q) => $q->where('status', $status),
            ])
            ->orderBy('closing_type')
            ->get();

        $productIds = $submissions
            ->flatMap(fn ($submission) => $submission->shortageAnswers->pluck('product_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $products = $productIds->isEmpty()
            ? collect()
            : Product::query()
                ->whereIn('id', $productIds)
                ->get(['id', 'consume_unit', 'unit', 'quantity_per_unit'])
                ->keyBy('id');

        $branchIds = $submissions->pluck('branch_id')->unique()->values();
        $stocks = ($branchIds->isEmpty() || $productIds->isEmpty())
            ? collect()
            : BranchRawMaterialStock::query()
                ->whereIn('branch_id', $branchIds)
                ->whereIn('product_id', $productIds)
                ->get()
                ->keyBy(fn ($row) => $row->branch_id.'|'.$row->product_id);

        $branches = $submissions
            ->groupBy('branch_id')
            ->map(function (Collection $rows) use ($products, $stocks, $status) {
                $branchId = (int) $rows->first()->branch_id;
                $branchName = $rows->first()?->branch?->name ?? '—';

                return [
                    'branch_id' => $branchId,
                    'branch_name' => $branchName,
                    'closings' => $rows->map(function (ClosingPhotoReportSubmission $submission) use ($products, $stocks, $status) {
                        $items = $submission->shortageAnswers
                            ->sortBy(fn ($a) => [$a->category_name, $a->title_snapshot])
                            ->values()
                            ->map(function ($a) use ($products, $stocks, $submission) {
                                $product = $a->product_id ? $products->get($a->product_id) : null;
                                $stockRow = $a->product_id
                                    ? $stocks->get($submission->branch_id.'|'.$a->product_id)
                                    : null;
                                $stockConsume = $a->product_id ? (float) ($stockRow?->stock ?? 0) : null;
                                $qpu = (float) ($product?->quantity_per_unit ?: 0);
                                $stockPieces = $stockConsume !== null && $qpu > 0
                                    ? round($stockConsume / $qpu, 2)
                                    : null;
                                $unit = $product?->consume_unit ?: ($product?->unit ?: null);

                                return [
                                    'id' => $a->id,
                                    'title' => $a->title_snapshot,
                                    'category_name' => $a->category_name ?: 'بدون فئة',
                                    'source' => $a->source,
                                    'status' => $a->status,
                                    'product_id' => $a->product_id,
                                    'branch_stock' => $stockConsume !== null ? round($stockConsume, 2) : null,
                                    'branch_stock_pieces' => $stockPieces,
                                    'branch_stock_unit' => $unit,
                                ];
                            })
                            ->all();

                        return [
                            'submission_id' => $submission->id,
                            'closing_type' => $submission->closing_type,
                            'closing_type_label' => $this->typeLabel($submission->closing_type),
                            'completed_at' => optional($submission->shortages_completed_at)?->toDateTimeString(),
                            'items_count' => count($items),
                            'items' => $items,
                            // backward-compatible aliases for needed filter views
                            'needed_count' => $status === ClosingPhotoReportShortageAnswer::STATUS_NEEDED ? count($items) : 0,
                            'needed_items' => $status === ClosingPhotoReportShortageAnswer::STATUS_NEEDED ? $items : [],
                        ];
                    })->values()->all(),
                ];
            })
            ->sortBy('branch_name')
            ->values()
            ->all();

        $availableDates = ClosingPhotoReportSubmission::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('shortages_completed_at')
            ->orderByDesc('business_date')
            ->limit(60)
            ->pluck('business_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique()
            ->values()
            ->all();

        $totalFiltered = collect($branches)->sum(fn ($b) => collect($b['closings'])->sum('items_count'));

        return [
            'business_date' => $date,
            'status' => $status,
            'latest_date' => $latestDate ? Carbon::parse($latestDate)->toDateString() : null,
            'available_dates' => $availableDates,
            'branches' => $branches,
            'total_filtered' => $totalFiltered,
            'total_needed' => $status === ClosingPhotoReportShortageAnswer::STATUS_NEEDED ? $totalFiltered : 0,
        ];
    }

    private function typeLabel(string $closingType): string
    {
        return ClosingPhotoReportItem::typeLabel($closingType);
    }

    private function tenantFor(User $user): ?Tenant
    {
        if (! $user->tenant_id) {
            return null;
        }

        return Tenant::query()->find($user->tenant_id);
    }

    private function normalizeTime(mixed $value, string $fallback): string
    {
        if ($value instanceof Carbon) {
            return $value->format('H:i:s');
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return $fallback;
        }

        if (preg_match('/^\d{2}:\d{2}$/', $raw)) {
            return $raw.':00';
        }

        if (preg_match('/^\d{2}:\d{2}:\d{2}/', $raw)) {
            return substr($raw, 0, 8);
        }

        return $fallback;
    }

    private function timeInRange(string $time, string $start, string $end): bool
    {
        if ($start <= $end) {
            return $time >= $start && $time <= $end;
        }

        return $time >= $start || $time <= $end;
    }

    private function windowMeta(Tenant $tenant, string $closingType): array
    {
        if ($closingType === ClosingPhotoReportItem::TYPE_EVENING) {
            return [
                'starts_at' => $this->normalizeTime($tenant->closing_evening_starts_at, '17:00:00'),
                'ends_at' => $this->normalizeTime($tenant->closing_evening_ends_at, '23:59:59'),
            ];
        }

        return [
            'starts_at' => $this->normalizeTime($tenant->closing_dawn_starts_at, '00:00:00'),
            'ends_at' => $this->normalizeTime($tenant->closing_dawn_ends_at, '06:59:59'),
        ];
    }
}
