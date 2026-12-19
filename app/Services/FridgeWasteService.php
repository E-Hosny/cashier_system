<?php

namespace App\Services;

use App\Models\BranchFridgeStock;
use App\Models\Employee;
use App\Models\FridgeProductConfig;
use App\Models\FridgeUnitBarcode;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FridgeWasteService
{
    /**
     * هل الوحدة منتهية الصلاحية حسب مدة صلاحية إعداد المنتج؟
     * العمر بأيام العمل (7 ص → 7 ص): صلاحية 2 = يوم التكويد كامل + يوم العمل التالي كامل،
     * وتنتهي مع بداية ثالث يوم عمل (الساعة 7 ص).
     */
    public function isUnitExpired(FridgeUnitBarcode $unit, ?int $shelfLifeDays): bool
    {
        if (! $shelfLifeDays || $shelfLifeDays < 1 || ! $unit->coded_at) {
            return false;
        }

        return $this->ageDaysForUnit($unit) >= $shelfLifeDays;
    }

    public function ageDaysForUnit(FridgeUnitBarcode $unit): ?int
    {
        if (! $unit->coded_at) {
            return null;
        }

        return Employee::businessDayAgeInDays($unit->coded_at);
    }

    /**
     * شرط SQL لعمر يوم العمل: DATEDIFF(يوم_العمل_الحالي, يوم_عمل_التكويد).
     * يفترض أن timestamps في قاعدة البيانات بنفس المنطقة الزمنية للتطبيق (Africa/Cairo).
     */
    private function businessDayAgeSql(string $codedAtColumn = 'fridge_unit_barcodes.coded_at'): string
    {
        $nowAnchor = Employee::businessDayAnchorFromNow();

        // قبل 7 ص = يوم العمل السابق؛ غير ذلك = تاريخ التقويم ليوم التكويد.
        $codedAnchor = "DATE(IF(TIME({$codedAtColumn}) < '07:00:00', DATE_SUB({$codedAtColumn}, INTERVAL 1 DAY), {$codedAtColumn}))";

        return 'DATEDIFF('.$this->quoteSqlDate($nowAnchor).', '.$codedAnchor.')';
    }

    private function quoteSqlDate(string $date): string
    {
        return "'".str_replace("'", "''", $date)."'";
    }

    /**
     * هل يجب عرض المتبقي صافياً (بدون المنتهي)؟
     */
    public function usesNetNonExpiredStock(?Tenant $tenant): bool
    {
        return (bool) ($tenant?->fridge_barcode_sale_enabled)
            && (bool) ($tenant?->fridge_expiry_waste_enabled);
    }

    /**
     * استبعاد وحدات منتهية الصلاحية من استعلام المخزون (متبقي صافي).
     * يطابق منطق isUnitExpired: عمر أيام العمل >= shelf_life_days.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\FridgeUnitBarcode>  $query
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\FridgeUnitBarcode>
     */
    public function constrainQueryToNonExpiredStock($query)
    {
        $ageSql = $this->businessDayAgeSql();

        return $query->where(function ($q) use ($ageSql) {
            $q->whereNull('coded_at')
                ->orWhereRaw(
                    "NOT EXISTS (
                        SELECT 1 FROM fridge_product_configs fpc
                        WHERE fpc.id = fridge_unit_barcodes.fridge_product_config_id
                          AND fpc.shelf_life_days IS NOT NULL
                          AND fpc.shelf_life_days > 0
                          AND {$ageSql} >= fpc.shelf_life_days
                    )"
                );
        });
    }

    /**
     * وحدات منتهية فقط (in_stock + تجاوزت الصلاحية).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\FridgeUnitBarcode>  $query
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\FridgeUnitBarcode>
     */
    public function constrainQueryToExpiredStock($query)
    {
        $ageSql = $this->businessDayAgeSql();

        return $query->whereNotNull('coded_at')
            ->whereRaw(
                "EXISTS (
                    SELECT 1 FROM fridge_product_configs fpc
                    WHERE fpc.id = fridge_unit_barcodes.fridge_product_config_id
                      AND fpc.shelf_life_days IS NOT NULL
                      AND fpc.shelf_life_days > 0
                      AND {$ageSql} >= fpc.shelf_life_days
                )"
            );
    }

    /**
     * وحدات منتهية الصلاحية في الفرع (للمودال الإجباري في الكاشير).
     *
     * @return array{
     *   enabled: bool,
     *   remaining_count: int,
     *   groups: list<array<string, mixed>>
     * }
     */
    public function expiredStockForBranch(?Tenant $tenant, int $branchId, bool $includeUnitCodes = false): array
    {
        $enabled = (bool) ($tenant?->fridge_barcode_sale_enabled)
            && (bool) ($tenant?->fridge_expiry_waste_enabled);

        if (! $enabled || ! $tenant) {
            return [
                'enabled' => false,
                'remaining_count' => 0,
                'groups' => [],
            ];
        }

        $configs = FridgeProductConfig::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->whereNotNull('shelf_life_days')
            ->where('shelf_life_days', '>', 0)
            ->get(['id', 'product_id', 'size', 'shelf_life_days'])
            ->keyBy('id');

        if ($configs->isEmpty()) {
            return [
                'enabled' => true,
                'remaining_count' => 0,
                'groups' => [],
            ];
        }

        $units = FridgeUnitBarcode::query()
            ->with(['product:id,name'])
            ->where('tenant_id', $tenant->id)
            ->where('branch_id', $branchId)
            ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
            ->whereIn('fridge_product_config_id', $configs->keys())
            ->whereNotNull('coded_at')
            ->orderBy('coded_at')
            ->orderBy('id')
            ->get()
            ->filter(function (FridgeUnitBarcode $unit) use ($configs) {
                $shelf = (int) ($configs->get($unit->fridge_product_config_id)?->shelf_life_days ?? 0);

                return $this->isUnitExpired($unit, $shelf);
            })
            ->values();

        $groups = $this->groupExpiredUnits($units, $configs, $includeUnitCodes);

        return [
            'enabled' => true,
            'remaining_count' => $units->count(),
            'groups' => $groups,
        ];
    }

    /**
     * @param  Collection<int, FridgeUnitBarcode>  $units
     * @param  Collection<int, FridgeProductConfig>  $configs
     * @return list<array<string, mixed>>
     */
    private function groupExpiredUnits(Collection $units, Collection $configs, bool $includeUnitCodes = false): array
    {
        return $units
            ->groupBy(fn (FridgeUnitBarcode $unit) => implode('|', [
                $unit->product_id,
                (string) ($unit->size ?? ''),
                optional($unit->coded_at)->toDateString() ?? '',
            ]))
            ->map(function ($groupUnits) use ($configs, $includeUnitCodes) {
                /** @var FridgeUnitBarcode $first */
                $first = $groupUnits->first();
                $codedAt = optional($first->coded_at)->toDateString();
                $ageDays = $this->ageDaysForUnit($first);
                $shelf = (int) ($configs->get($first->fridge_product_config_id)?->shelf_life_days ?? 0);

                $row = [
                    'key' => $first->product_id.'|'.($first->size ?? '').'|'.$codedAt,
                    'product_id' => (int) $first->product_id,
                    'product_name' => $first->product?->name ?? '—',
                    'size' => (string) ($first->size ?? ''),
                    'coded_at' => $codedAt,
                    'quantity' => $groupUnits->count(),
                    'age_days' => $ageDays,
                    'shelf_life_days' => $shelf,
                    'age_label' => $this->ageLabel($ageDays),
                ];

                // لا تُرسل الأكواد لواجهة الكاشير حتى لا يُنسخ الرقم بدل المسح من الاستيكر
                if ($includeUnitCodes) {
                    $row['units'] = $groupUnits->map(fn (FridgeUnitBarcode $unit) => [
                        'id' => $unit->id,
                        'unit_code' => $unit->unit_code,
                        'short_code' => $unit->short_code,
                        'coded_at' => optional($unit->coded_at)->toDateString(),
                    ])->values()->all();
                }

                return $row;
            })
            ->sortBy([
                ['product_name', 'asc'],
                ['size', 'asc'],
                ['coded_at', 'asc'],
            ])
            ->values()
            ->all();
    }

    /**
     * هالك وحدة منتهية الصلاحية فقط (من مودال الكاشير الإجباري).
     *
     * @return array{
     *   wasted: array<string, mixed>,
     *   expiry_waste: array{enabled: bool, remaining_count: int, groups: list<array<string, mixed>>}
     * }
     */
    public function wasteExpiredByUnitCode(
        Tenant $tenant,
        int $branchId,
        string $unitCode,
        User $user,
        ?string $note = null
    ): array {
        if (! $tenant->fridge_barcode_sale_enabled || ! $tenant->fridge_expiry_waste_enabled) {
            throw new RuntimeException('ميزة هالك المنتجات المنتهية غير مفعّلة.');
        }

        $raw = trim($unitCode);
        if ($raw === '') {
            throw new RuntimeException('أدخل باركود الوحدة أو الرقم الرباعي من الاستيكر.');
        }

        $note = $note !== null ? trim($note) : null;
        if ($note === '') {
            $note = null;
        }
        $note = $note ?: 'منتهي الصلاحية — سحب إجباري من الكاشير';

        $barcodeService = app(FridgeUnitBarcodeService::class);

        $wasted = DB::transaction(function () use ($tenant, $branchId, $raw, $user, $note, $barcodeService) {
            $upper = strtoupper($raw);
            $short = $barcodeService->normalizeShortCode($raw);

            $query = FridgeUnitBarcode::query()
                ->with(['product:id,name', 'config:id,shelf_life_days'])
                ->where('tenant_id', $tenant->id)
                ->where('branch_id', $branchId);

            if (preg_match('/^FU[A-Z0-9]{8,}$/', $upper)) {
                $unit = (clone $query)->where('unit_code', $upper)->lockForUpdate()->first();
            } elseif ($short) {
                $unit = (clone $query)
                    ->where('short_code', $short)
                    ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();
            } else {
                $unit = null;
            }

            if (! $unit) {
                throw new RuntimeException('كود الوحدة غير معروف أو لا يخص وحدات منتهية الصلاحية في هذا الفرع.');
            }

            if ($unit->status !== FridgeUnitBarcode::STATUS_IN_STOCK) {
                throw new RuntimeException('هذه الوحدة غير متاحة في المخزون.');
            }

            $shelf = $unit->config?->shelf_life_days;
            if (! $this->isUnitExpired($unit, $shelf !== null ? (int) $shelf : null)) {
                throw new RuntimeException('هذه الوحدة ليست منتهية الصلاحية — امسح فقط الأكواد الظاهرة في قائمة المنتهي.');
            }

            $unit->update([
                'status' => FridgeUnitBarcode::STATUS_WASTED,
                'wasted_at' => now(),
                'wasted_by' => $user->id,
                'waste_note' => $note,
            ]);

            BranchFridgeStock::deduct(
                $branchId,
                (int) $unit->product_id,
                (string) ($unit->size ?? ''),
                1.0,
                $tenant->id
            );

            return [
                'id' => (int) $unit->id,
                'unit_code' => $unit->unit_code,
                'short_code' => $unit->short_code,
                'product_name' => $unit->product?->name ?? '—',
                'size' => (string) ($unit->size ?? ''),
                'coded_at' => optional($unit->coded_at)->toDateString(),
            ];
        });

        return [
            'wasted' => $wasted,
            'expiry_waste' => $this->expiredStockForBranch($tenant->fresh(), $branchId, false),
        ];
    }

    /**
     * @return array{
     *   stock_total: int,
     *   groups: list<array<string, mixed>>,
     *   recent_waste: list<array<string, mixed>>
     * }
     */
    public function buildForBranch(int $tenantId, int $branchId): array
    {
        $inStock = FridgeUnitBarcode::query()
            ->with(['product:id,name'])
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
            ->whereNotNull('coded_at')
            ->orderBy('coded_at')
            ->orderBy('id')
            ->get();

        $grouped = $inStock
            ->groupBy(fn (FridgeUnitBarcode $unit) => implode('|', [
                $unit->product_id,
                (string) ($unit->size ?? ''),
                optional($unit->coded_at)->toDateString() ?? '',
            ]))
            ->map(function ($units) {
                /** @var FridgeUnitBarcode $first */
                $first = $units->first();
                $codedAt = optional($first->coded_at)->toDateString();
                $ageDays = $this->ageDaysForUnit($first);

                return [
                    'key' => $first->product_id.'|'.($first->size ?? '').'|'.$codedAt,
                    'product_id' => (int) $first->product_id,
                    'product_name' => $first->product?->name ?? '—',
                    'size' => (string) ($first->size ?? ''),
                    'coded_at' => $codedAt,
                    'quantity' => $units->count(),
                    'age_days' => $ageDays,
                    'age_label' => $this->ageLabel($ageDays),
                    'units' => $units->map(fn (FridgeUnitBarcode $unit) => [
                        'id' => $unit->id,
                        'unit_code' => $unit->unit_code,
                        'short_code' => $unit->short_code,
                        'coded_at' => optional($unit->coded_at)->toDateString(),
                    ])->values()->all(),
                ];
            })
            ->sortBy([
                ['product_name', 'asc'],
                ['size', 'asc'],
                ['coded_at', 'asc'],
            ])
            ->values()
            ->all();

        $recent = FridgeUnitBarcode::query()
            ->with(['product:id,name', 'wastedByUser:id,name'])
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId)
            ->where('status', FridgeUnitBarcode::STATUS_WASTED)
            ->orderByDesc('wasted_at')
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (FridgeUnitBarcode $unit) => [
                'id' => $unit->id,
                'product_name' => $unit->product?->name ?? '—',
                'size' => (string) ($unit->size ?? ''),
                'unit_code' => $unit->unit_code,
                'short_code' => $unit->short_code,
                'coded_at' => optional($unit->coded_at)->toDateString(),
                'wasted_at' => optional($unit->wasted_at)?->format('Y-m-d H:i'),
                'wasted_by_name' => $unit->wastedByUser?->name,
                'waste_note' => $unit->waste_note,
            ])
            ->values()
            ->all();

        return [
            'stock_total' => $inStock->count(),
            'groups' => $grouped,
            'recent_waste' => $recent,
        ];
    }

    /**
     * تسجيل هالك لوحدة بباركودها (FU) أو بالرقم الرباعي من الاستيكر.
     *
     * @return array{
     *   id: int,
     *   unit_code: string,
     *   short_code: ?string,
     *   product_name: string,
     *   size: string,
     *   coded_at: ?string
     * }
     */
    public function wasteByUnitCode(
        int $tenantId,
        int $branchId,
        string $unitCode,
        User $user,
        ?string $note = null
    ): array {
        $raw = trim($unitCode);
        if ($raw === '') {
            throw new RuntimeException('أدخل باركود الوحدة أو الرقم الرباعي من الاستيكر.');
        }

        $note = $note !== null ? trim($note) : null;
        if ($note === '') {
            $note = null;
        }

        $barcodeService = app(FridgeUnitBarcodeService::class);

        return DB::transaction(function () use ($tenantId, $branchId, $raw, $user, $note, $barcodeService) {
            $upper = strtoupper($raw);
            $short = $barcodeService->normalizeShortCode($raw);

            $query = FridgeUnitBarcode::query()
                ->with('product:id,name')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId);

            if (preg_match('/^FU[A-Z0-9]{8,}$/', $upper)) {
                $unit = (clone $query)->where('unit_code', $upper)->lockForUpdate()->first();
            } elseif ($short) {
                $unit = (clone $query)
                    ->where('short_code', $short)
                    ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();
            } else {
                $unit = null;
            }

            if (! $unit) {
                throw new RuntimeException('كود الوحدة غير معروف.');
            }

            if ($unit->status === FridgeUnitBarcode::STATUS_WASTED) {
                throw new RuntimeException('هذه الوحدة مسجّلة كهالك مسبقاً.');
            }

            if ($unit->status === FridgeUnitBarcode::STATUS_SOLD) {
                throw new RuntimeException('هذه الوحدة تم بيعها مسبقاً ولا يمكن تسجيلها كهالك.');
            }

            if ($unit->status === FridgeUnitBarcode::STATUS_SHORTAGE) {
                throw new RuntimeException('هذه الوحدة مسجّلة كعجز تقفيلة ولا يمكن تسجيلها كهالك.');
            }

            if ($unit->status !== FridgeUnitBarcode::STATUS_IN_STOCK) {
                throw new RuntimeException('هذه الوحدة غير متاحة في المخزون.');
            }

            $unit->update([
                'status' => FridgeUnitBarcode::STATUS_WASTED,
                'wasted_at' => now(),
                'wasted_by' => $user->id,
                'waste_note' => $note,
            ]);

            BranchFridgeStock::deduct(
                $branchId,
                (int) $unit->product_id,
                (string) ($unit->size ?? ''),
                1.0,
                $tenantId
            );

            return [
                'id' => (int) $unit->id,
                'unit_code' => $unit->unit_code,
                'short_code' => $unit->short_code,
                'product_name' => $unit->product?->name ?? '—',
                'size' => (string) ($unit->size ?? ''),
                'coded_at' => optional($unit->coded_at)->toDateString(),
            ];
        });
    }

    private function ageLabel(?int $ageDays): string
    {
        if ($ageDays === null) {
            return '—';
        }
        if ($ageDays === 0) {
            return 'يوم العمل الحالي';
        }
        if ($ageDays === 1) {
            return 'يوم العمل السابق';
        }
        if ($ageDays === 2) {
            return 'قبل يومَي عمل';
        }

        return 'منذ '.$ageDays.' أيام عمل';
    }
}
