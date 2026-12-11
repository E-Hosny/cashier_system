<?php

namespace App\Services;

use App\Models\BranchFridgeStock;
use App\Models\FridgeUnitBarcode;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FridgeWasteService
{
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
                $ageDays = $codedAt ? Carbon::parse($codedAt)->startOfDay()->diffInDays(Carbon::today()) : null;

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
            return 'اليوم';
        }
        if ($ageDays === 1) {
            return 'أمس';
        }
        if ($ageDays === 2) {
            return 'قبل أمس';
        }

        return 'منذ '.$ageDays.' أيام';
    }
}
