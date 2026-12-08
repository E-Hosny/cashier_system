<?php

namespace App\Services;

use App\Models\BranchFridgeStock;
use App\Models\BranchRawMaterialStock;
use App\Models\FridgePendingLabel;
use App\Models\FridgeProductConfig;
use App\Models\RawMaterialPendingLabel;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PendingLabelReceiveService
{
    public function __construct(
        private FridgeUnitBarcodeService $unitBarcodes
    ) {}

    /**
     * استلام كود مواد خام إلى فرع (نفس أثر سحب الفرع).
     *
     * @return array{line_count: int, warnings: list<string>, label: RawMaterialPendingLabel}
     */
    public function receiveRaw(RawMaterialPendingLabel $label, int $branchId, ?User $user = null): array
    {
        if ($label->status !== RawMaterialPendingLabel::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'label_code' => 'الكود غير صالح أو تم سحبه مسبقاً.',
            ]);
        }

        $lines = $label->resolveLines();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'label_code' => 'الملصق فارغ.',
            ]);
        }

        $warnings = [];
        $lineCount = 0;

        DB::transaction(function () use ($label, $lines, $branchId, $user, &$warnings, &$lineCount) {
            foreach ($lines as $line) {
                $product = $line->product;
                if (! $product || $product->type !== 'raw') {
                    continue;
                }

                $amount = (float) $line->consume_amount;
                $centralBefore = (float) $product->stock;
                if ($centralBefore < $amount) {
                    $warnings[] = $product->name;
                }

                $product->decrement('stock', $amount);

                BranchRawMaterialStock::adjust($branchId, $product->id, $amount, $product->tenant_id);

                StockMovement::create([
                    'product_id' => $product->id,
                    'branch_id' => $branchId,
                    'quantity' => $amount,
                    'type' => 'branch_pull',
                    'tenant_id' => $product->tenant_id,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'quantity' => -$amount,
                    'type' => 'branch_pull_central',
                    'tenant_id' => $product->tenant_id,
                ]);

                $lineCount++;
            }

            if ($lineCount === 0) {
                throw ValidationException::withMessages([
                    'label_code' => 'المادة المرتبطة بهذا الكود غير صالحة.',
                ]);
            }

            $label->update([
                'status' => RawMaterialPendingLabel::STATUS_RECEIVED,
                'branch_id' => $branchId,
                'received_at' => now(),
                'received_by' => $user?->id,
            ]);
        });

        return [
            'line_count' => $lineCount,
            'warnings' => array_values(array_unique($warnings)),
            'label' => $label->fresh(['product', 'branch', 'receivedBy', 'items.product']),
        ];
    }

    /**
     * استلام كود ثلاجة إلى فرع.
     *
     * @return array{line_count: int, label: FridgePendingLabel}
     */
    public function receiveFridge(FridgePendingLabel $label, int $branchId, ?User $user = null): array
    {
        if ($label->status !== FridgePendingLabel::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'label_code' => 'كود التلاجة غير صالح أو تم سحبه مسبقاً.',
            ]);
        }

        $lines = $label->resolveLines();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'label_code' => 'الملصق فارغ.',
            ]);
        }

        $count = 0;

        DB::transaction(function () use ($label, $lines, $branchId, $user, &$count) {
            foreach ($lines as $line) {
                $config = $line->config ?? FridgeProductConfig::find($line->fridge_product_config_id);
                if (! $config) {
                    continue;
                }

                BranchFridgeStock::adjust(
                    $branchId,
                    $config->product_id,
                    $config->size ?? '',
                    (float) $line->unit_count,
                    $label->tenant_id
                );
                $count++;
            }

            if ($count === 0) {
                throw ValidationException::withMessages([
                    'label_code' => 'المنتجات المرتبطة بهذا الكود غير صالحة.',
                ]);
            }

            $label->update([
                'status' => FridgePendingLabel::STATUS_RECEIVED,
                'branch_id' => $branchId,
                'received_at' => now(),
                'received_by' => $user?->id,
            ]);

            $this->unitBarcodes->createUnitsForReceivedLabel($label->fresh(['items']));
        });

        return [
            'line_count' => $count,
            'label' => $label->fresh(['product', 'branch', 'receivedBy', 'items.product', 'unitBarcodes']),
        ];
    }
}
