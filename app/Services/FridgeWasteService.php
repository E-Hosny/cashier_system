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
     * @return array{wasted_count: int, product_name: string, coded_at: string}
     */
    public function wasteGroup(
        int $tenantId,
        int $branchId,
        int $productId,
        string $size,
        string $codedAtDate,
        int $quantity,
        User $user,
        ?string $note = null
    ): array {
        if ($quantity < 1) {
            throw new RuntimeException('كمية الهالك يجب أن تكون 1 على الأقل.');
        }

        $codedAtDate = Carbon::parse($codedAtDate)->toDateString();
        $note = $note !== null ? trim($note) : null;
        if ($note === '') {
            $note = null;
        }

        return DB::transaction(function () use (
            $tenantId,
            $branchId,
            $productId,
            $size,
            $codedAtDate,
            $quantity,
            $user,
            $note
        ) {
            $units = FridgeUnitBarcode::query()
                ->with('product:id,name')
                ->where('tenant_id', $tenantId)
                ->where('branch_id', $branchId)
                ->where('product_id', $productId)
                ->where('size', $size)
                ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                ->whereDate('coded_at', $codedAtDate)
                ->orderBy('coded_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->limit($quantity)
                ->get();

            if ($units->count() < $quantity) {
                throw new RuntimeException(
                    'الكمية المطلوبة أكبر من المتاح لهذا التاريخ (متاح '.$units->count().').'
                );
            }

            $now = now();
            foreach ($units as $unit) {
                $unit->update([
                    'status' => FridgeUnitBarcode::STATUS_WASTED,
                    'wasted_at' => $now,
                    'wasted_by' => $user->id,
                    'waste_note' => $note,
                ]);
            }

            BranchFridgeStock::deduct(
                $branchId,
                $productId,
                $size,
                (float) $quantity,
                $tenantId
            );

            $productName = $units->first()?->product?->name ?? '—';

            return [
                'wasted_count' => $quantity,
                'product_name' => $productName,
                'coded_at' => $codedAtDate,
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
