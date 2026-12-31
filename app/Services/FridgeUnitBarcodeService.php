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
                    'ingredient_mode' => $line->ingredient_mode,
                    'unit_code' => $this->generateUnitCode(),
                    'short_code' => $this->generateShortCode((int) $label->branch_id),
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
     * كود رقمي من 4 خانات — بديل يدوي للباركود (فريد بين وحدات in_stock لنفس الفرع).
     */
    public function generateShortCode(int $branchId): string
    {
        $used = FridgeUnitBarcode::query()
            ->where('branch_id', $branchId)
            ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
            ->whereNotNull('short_code')
            ->where('short_code', '!=', '')
            ->pluck('short_code')
            ->flip()
            ->all();

        for ($i = 0; $i < 80; $i++) {
            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            if (! isset($used[$code])) {
                return $code;
            }
        }

        for ($n = 0; $n <= 9999; $n++) {
            $code = str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            if (! isset($used[$code])) {
                return $code;
            }
        }

        throw new \RuntimeException('لا تتوفر أكواد قصيرة متاحة لهذا الفرع (اكتملت 0000–9999 في المخزون).');
    }

    public function normalizeShortCode(mixed $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);
        if ($digits === null || $digits === '') {
            return null;
        }

        if (strlen($digits) > 4) {
            $digits = substr($digits, -4);
        }

        return str_pad($digits, 4, '0', STR_PAD_LEFT);
    }

    /**
     * ابحث عن وحدة in_stock بالباركود الكامل أو بالكود القصير (4 أرقام).
     */
    public function findInStockUnitByScan(string $raw, int $tenantId, int $branchId): ?FridgeUnitBarcode
    {
        $raw = strtoupper(trim($raw));
        if ($raw === '') {
            return null;
        }

        $query = FridgeUnitBarcode::query()
            ->where('tenant_id', $tenantId)
            ->where('branch_id', $branchId);

        if (preg_match('/^FU[A-Z0-9]{8,}$/', $raw)) {
            return (clone $query)->where('unit_code', $raw)->first();
        }

        $short = $this->normalizeShortCode($raw);
        if (! $short) {
            return null;
        }

        return (clone $query)
            ->where('short_code', $short)
            ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
            ->orderBy('id')
            ->first();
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
