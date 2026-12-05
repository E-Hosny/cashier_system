<?php

namespace App\Services;

use App\Models\FridgePendingLabel;
use App\Models\FridgeProductConfig;
use App\Models\FridgeUnitBarcode;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class FridgeUnitBarcodeService
{
    public function tenantEnabled(?int $tenantId): bool
    {
        if (! $tenantId) {
            return false;
        }

        return (bool) Tenant::query()->whereKey($tenantId)->value('fridge_barcode_sale_enabled');
    }

    public function configRequiresUnitBarcode(FridgeProductConfig $config, ?Tenant $tenant = null): bool
    {
        $tenant ??= Tenant::query()->find($config->tenant_id);
        if (! $tenant || ! $tenant->fridge_barcode_sale_enabled) {
            return false;
        }

        return ! (bool) $config->exclude_from_barcode_sale;
    }

    /**
     * إنشاء باركود وحدة لكل قطعة فعلية بعد سحب/تحويل كود التلاجة.
     *
     * @return Collection<int, FridgeUnitBarcode>
     */
    public function createUnitsForReceivedLabel(FridgePendingLabel $label): Collection
    {
        if (! $this->tenantEnabled((int) $label->tenant_id)) {
            return collect();
        }

        if ($label->unitBarcodes()->exists()) {
            return $label->unitBarcodes()->get();
        }

        $lines = $label->resolveLines();
        if ($lines->isEmpty() || ! $label->branch_id) {
            return collect();
        }

        $configIds = $lines->pluck('fridge_product_config_id')->filter()->unique()->values();
        $configs = FridgeProductConfig::query()
            ->whereIn('id', $configIds)
            ->get()
            ->keyBy('id');

        $tenant = Tenant::query()->find($label->tenant_id);
        $codedAt = $label->created_at ?? now();
        $created = collect();

        foreach ($lines as $line) {
            $config = $configs->get($line->fridge_product_config_id)
                ?? FridgeProductConfig::query()->find($line->fridge_product_config_id);
            if (! $config || ! $this->configRequiresUnitBarcode($config, $tenant)) {
                continue;
            }

            $count = (int) max(1, (int) round((float) $line->unit_count));
            for ($i = 0; $i < $count; $i++) {
                $created->push(FridgeUnitBarcode::create([
                    'tenant_id' => $label->tenant_id,
                    'fridge_pending_label_id' => $label->id,
                    'fridge_product_config_id' => $config->id,
                    'product_id' => $config->product_id,
                    'size' => $config->size ?? '',
                    'unit_code' => $this->generateUnitCode(),
                    'coded_at' => $codedAt,
                    'printed_at' => null,
                    'status' => FridgeUnitBarcode::STATUS_IN_STOCK,
                    'branch_id' => $label->branch_id,
                ]));
            }
        }

        return $created;
    }

    public function generateUnitCode(): string
    {
        for ($i = 0; $i < 20; $i++) {
            $code = 'FU'.strtoupper(Str::random(8));
            if (! FridgeUnitBarcode::query()->where('unit_code', $code)->exists()) {
                return $code;
            }
        }

        return 'FU'.strtoupper(Str::random(10));
    }

    /**
     * @return array{total:int,printed:int,unprinted:int,status:string}
     */
    public function printStatusForLabel(FridgePendingLabel $label): array
    {
        $units = $label->relationLoaded('unitBarcodes')
            ? $label->unitBarcodes
            : $label->unitBarcodes()->get(['id', 'printed_at']);

        $total = $units->count();
        $printed = $units->filter(fn (FridgeUnitBarcode $u) => $u->printed_at !== null)->count();
        $unprinted = $total - $printed;

        $status = 'none';
        if ($total > 0) {
            $status = $unprinted === 0 ? 'printed' : ($printed === 0 ? 'unprinted' : 'partial');
        }

        return [
            'total' => $total,
            'printed' => $printed,
            'unprinted' => $unprinted,
            'status' => $status,
        ];
    }

    public function markPrinted(iterable $unitIds): int
    {
        return FridgeUnitBarcode::query()
            ->whereIn('id', collect($unitIds)->filter()->all())
            ->whereNull('printed_at')
            ->update(['printed_at' => now()]);
    }
}
