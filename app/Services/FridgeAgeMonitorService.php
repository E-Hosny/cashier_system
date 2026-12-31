<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\FridgeUnitBarcode;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class FridgeAgeMonitorService
{
    public const BUCKET_TODAY = 'today';

    public const BUCKET_YESTERDAY = 'yesterday';

    public const BUCKET_DAY_BEFORE = 'day_before';

    public const BUCKET_OLDER = 'older';

    /**
     * @return array{
     *   as_of: string,
     *   business_day_label: string,
     *   summary: array<string, int>,
     *   branches: list<array<string, mixed>>,
     *   legend: list<array{key: string, label: string, color: string}>
     * }
     */
    public function build(int $tenantId): array
    {
        $today = Carbon::today();
        $anchor = Employee::businessDayAnchorFromNow();
        [$dayStart, $dayEnd] = Employee::businessDayBoundsForAnchor($anchor);

        $branches = Branch::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $inStock = $this->codedUnitsQuery($tenantId)
            ->with(['product:id,name'])
            ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
            ->whereNotNull('branch_id')
            ->orderBy('coded_at')
            ->orderBy('id')
            ->get();

        $soldToday = $this->codedUnitsQuery($tenantId)
            ->with(['product:id,name'])
            ->where('status', FridgeUnitBarcode::STATUS_SOLD)
            ->whereBetween('sold_at', [$dayStart, $dayEnd])
            ->orderBy('sold_at')
            ->get();

        $wastedRecent = $this->codedUnitsQuery($tenantId)
            ->with(['product:id,name', 'wastedByUser:id,name'])
            ->where('status', FridgeUnitBarcode::STATUS_WASTED)
            ->whereNotNull('branch_id')
            ->orderByDesc('wasted_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $wastedToday = $wastedRecent->filter(function (FridgeUnitBarcode $unit) use ($dayStart, $dayEnd) {
            if (! $unit->wasted_at) {
                return false;
            }

            return $unit->wasted_at->betweenIncluded($dayStart, $dayEnd);
        });

        $branchPayload = [];
        $summary = [
            'in_stock_total' => $inStock->count(),
            'sold_today_total' => $soldToday->count(),
            'wasted_today_total' => $wastedToday->count(),
            'stale_units' => 0,
            'fifo_alerts' => 0,
            'sold_while_older_exists' => 0,
        ];

        foreach ($branches as $branch) {
            $branchStock = $inStock->where('branch_id', $branch->id)->values();
            $branchSold = $soldToday->where('branch_id', $branch->id)->values();
            $branchWasted = $wastedRecent->where('branch_id', $branch->id)->values();
            $branchWastedToday = $wastedToday->where('branch_id', $branch->id)->values();

            $products = $this->buildProductShelves($branchStock, $branchSold, $today);
            $fifoAlerts = $this->buildFifoAlerts($branchStock, $branchSold, $today);
            $soldByAge = $this->countByAgeBucket($branchSold, $today);
            $stockByAge = $this->countByAgeBucket($branchStock, $today);
            $wastedByAge = $this->countByAgeBucket($branchWastedToday, $today);

            $stale = (int) ($stockByAge[self::BUCKET_OLDER] ?? 0) + (int) ($stockByAge[self::BUCKET_DAY_BEFORE] ?? 0);
            $summary['stale_units'] += $stale;
            $summary['fifo_alerts'] += count($fifoAlerts);
            $summary['sold_while_older_exists'] += collect($fifoAlerts)->sum('sold_newer_count');

            $branchPayload[] = [
                'id' => $branch->id,
                'name' => $branch->name,
                'stock_total' => $branchStock->count(),
                'sold_today_total' => $branchSold->count(),
                'wasted_today_total' => $branchWastedToday->count(),
                'stock_by_age' => $stockByAge,
                'sold_by_age' => $soldByAge,
                'wasted_today_by_age' => $wastedByAge,
                'products' => $products,
                'fifo_alerts' => $fifoAlerts,
                'waste_details' => $branchWasted->take(50)->map(fn (FridgeUnitBarcode $unit) => [
                    'id' => $unit->id,
                    'product_name' => $unit->product?->name ?? '—',
                    'size' => ($unit->size ?? '') !== '' ? $unit->size : null,
                    'unit_code' => $unit->unit_code,
                    'short_code' => $unit->short_code,
                    'coded_at' => $unit->coded_at?->format('Y-m-d'),
                    'age_days' => $this->ageDays($unit->coded_at, $today),
                    'bucket' => $this->bucketFor($unit->coded_at, $today),
                    'wasted_at' => $unit->wasted_at?->format('Y-m-d H:i'),
                    'wasted_by_name' => $unit->wastedByUser?->name,
                    'waste_note' => $unit->waste_note,
                    'is_today' => $unit->wasted_at
                        ? $unit->wasted_at->betweenIncluded($dayStart, $dayEnd)
                        : false,
                ])->values()->all(),
            ];
        }

        return [
            'as_of' => $today->toDateString(),
            'business_day_label' => Employee::periodTextForAnchorDate($anchor),
            'summary' => $summary,
            'branches' => $branchPayload,
            'legend' => [
                ['key' => self::BUCKET_TODAY, 'label' => 'مكتود اليوم', 'color' => 'green'],
                ['key' => self::BUCKET_YESTERDAY, 'label' => 'أمس', 'color' => 'yellow'],
                ['key' => self::BUCKET_DAY_BEFORE, 'label' => 'قبل أمس', 'color' => 'orange'],
                ['key' => self::BUCKET_OLDER, 'label' => 'أقدم', 'color' => 'red'],
            ],
        ];
    }

    /**
     * وحدات المنتجات المباعة بالباركود فقط. البيع اليدوي خارج مراقبة التكويد.
     */
    private function codedUnitsQuery(int $tenantId)
    {
        return FridgeUnitBarcode::query()
            ->where('tenant_id', $tenantId)
            ->whereDoesntHave('config', fn ($query) => $query->where('exclude_from_barcode_sale', true));
    }

    /**
     * @param  Collection<int, FridgeUnitBarcode>  $stock
     * @param  Collection<int, FridgeUnitBarcode>  $soldToday
     * @return list<array<string, mixed>>
     */
    private function buildProductShelves(Collection $stock, Collection $soldToday, Carbon $today): array
    {
        $grouped = $stock->groupBy(fn (FridgeUnitBarcode $u) => $u->product_id.'|'.($u->size ?? ''));

        $shelves = [];
        foreach ($grouped as $key => $units) {
            /** @var Collection<int, FridgeUnitBarcode> $units */
            $first = $units->first();
            $productId = (int) $first->product_id;
            $size = (string) ($first->size ?? '');
            $soldForSku = $soldToday->filter(
                fn (FridgeUnitBarcode $u) => (int) $u->product_id === $productId && (string) ($u->size ?? '') === $size
            );

            $byAge = $this->countByAgeBucket($units, $today);
            $oldest = $units->sortBy(fn (FridgeUnitBarcode $u) => $u->coded_at?->timestamp ?? 0)->first();
            $newest = $units->sortByDesc(fn (FridgeUnitBarcode $u) => $u->coded_at?->timestamp ?? 0)->first();

            $shelves[] = [
                'key' => $key,
                'product_id' => $productId,
                'product_name' => $first->product?->name ?? '—',
                'size' => $size !== '' ? $size : null,
                'total' => $units->count(),
                'by_age' => $byAge,
                'oldest_coded_at' => $oldest?->coded_at?->format('Y-m-d'),
                'newest_coded_at' => $newest?->coded_at?->format('Y-m-d'),
                'sold_today' => $soldForSku->count(),
                'sold_today_by_age' => $this->countByAgeBucket($soldForSku, $today),
                'units' => $units->map(fn (FridgeUnitBarcode $u) => [
                    'id' => $u->id,
                    'unit_code' => $u->unit_code,
                    'short_code' => $u->short_code,
                    'coded_at' => $u->coded_at?->format('Y-m-d'),
                    'age_days' => $this->ageDays($u->coded_at, $today),
                    'bucket' => $this->bucketFor($u->coded_at, $today),
                ])->values()->all(),
            ];
        }

        usort($shelves, function (array $a, array $b) {
            $aStale = ($a['by_age'][self::BUCKET_OLDER] ?? 0) + ($a['by_age'][self::BUCKET_DAY_BEFORE] ?? 0);
            $bStale = ($b['by_age'][self::BUCKET_OLDER] ?? 0) + ($b['by_age'][self::BUCKET_DAY_BEFORE] ?? 0);
            if ($aStale !== $bStale) {
                return $bStale <=> $aStale;
            }

            return strcmp($a['product_name'], $b['product_name']);
        });

        return $shelves;
    }

    /**
     * تنبيه: بيع وحدة أحدث بينما ما زالت وحدات أقدم في التلاجة.
     * المقارنة بتاريخ التكويد (يوم فقط) وليس بالساعة داخل نفس اليوم.
     *
     * @param  Collection<int, FridgeUnitBarcode>  $stock
     * @param  Collection<int, FridgeUnitBarcode>  $soldToday
     * @return list<array<string, mixed>>
     */
    private function buildFifoAlerts(Collection $stock, Collection $soldToday, Carbon $today): array
    {
        $alerts = [];
        $stockGroups = $stock->groupBy(fn (FridgeUnitBarcode $u) => $u->product_id.'|'.($u->size ?? ''));

        foreach ($stockGroups as $key => $stockUnits) {
            $first = $stockUnits->first();
            $productId = (int) $first->product_id;
            $size = (string) ($first->size ?? '');
            $oldestStock = $stockUnits->sortBy(fn (FridgeUnitBarcode $u) => $u->coded_at?->timestamp ?? PHP_INT_MAX)->first();
            if (! $oldestStock?->coded_at) {
                continue;
            }

            $oldestDate = $oldestStock->coded_at->toDateString();

            $soldNewer = $soldToday->filter(function (FridgeUnitBarcode $u) use ($productId, $size, $oldestDate) {
                if ((int) $u->product_id !== $productId || (string) ($u->size ?? '') !== $size) {
                    return false;
                }
                if (! $u->coded_at) {
                    return false;
                }

                // أحدث = تاريخ تكويد لاحق ليوم الأقدم المتبقي (نفس اليوم لا يُعد مخالفة)
                return $u->coded_at->toDateString() > $oldestDate;
            });

            if ($soldNewer->isEmpty()) {
                continue;
            }

            $alerts[] = [
                'key' => $key,
                'product_name' => $first->product?->name ?? '—',
                'size' => $size !== '' ? $size : null,
                'oldest_in_stock' => $oldestDate,
                'oldest_age_days' => $this->ageDays($oldestStock->coded_at, $today),
                'oldest_bucket' => $this->bucketFor($oldestStock->coded_at, $today),
                'older_units_left' => $stockUnits->filter(
                    fn (FridgeUnitBarcode $u) => $u->coded_at && $u->coded_at->toDateString() <= $oldestDate
                )->count(),
                'sold_newer_count' => $soldNewer->count(),
                'sold_newer_dates' => $soldNewer
                    ->map(fn (FridgeUnitBarcode $u) => $u->coded_at?->format('Y-m-d'))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all(),
                'message' => sprintf(
                    'تم بيع %d وحدة أحدث اليوم بينما ما زال بالصنف وحدات مكتودة منذ %s',
                    $soldNewer->count(),
                    $oldestDate
                ),
            ];
        }

        usort($alerts, fn ($a, $b) => $b['oldest_age_days'] <=> $a['oldest_age_days']);

        return $alerts;
    }

    /**
     * @param  Collection<int, FridgeUnitBarcode>  $units
     * @return array<string, int>
     */
    private function countByAgeBucket(Collection $units, Carbon $today): array
    {
        $counts = [
            self::BUCKET_TODAY => 0,
            self::BUCKET_YESTERDAY => 0,
            self::BUCKET_DAY_BEFORE => 0,
            self::BUCKET_OLDER => 0,
        ];

        foreach ($units as $unit) {
            $bucket = $this->bucketFor($unit->coded_at, $today);
            $counts[$bucket] = ($counts[$bucket] ?? 0) + 1;
        }

        return $counts;
    }

    private function ageDays(?Carbon $codedAt, Carbon $today): int
    {
        if (! $codedAt) {
            return 999;
        }

        return (int) $codedAt->copy()->startOfDay()->diffInDays($today->copy()->startOfDay());
    }

    private function bucketFor(?Carbon $codedAt, Carbon $today): string
    {
        $days = $this->ageDays($codedAt, $today);

        return match (true) {
            $days <= 0 => self::BUCKET_TODAY,
            $days === 1 => self::BUCKET_YESTERDAY,
            $days === 2 => self::BUCKET_DAY_BEFORE,
            default => self::BUCKET_OLDER,
        };
    }
}
