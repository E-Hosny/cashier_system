<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\BranchFridgeStock;
use App\Models\FridgeProductConfig;
use App\Models\FridgeUnitBarcode;
use App\Models\Tenant;
use App\Services\FridgeUnitBarcodeService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * بيانات تجريبية لمراقبة أعمار التلاجة (محلي).
 * php artisan db:seed --class=FridgeAgeMonitorDemoSeeder
 */
class FridgeAgeMonitorDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $tenant->update(['fridge_barcode_sale_enabled' => true]);

        $branches = Branch::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($branches->isEmpty()) {
            $this->command?->error('لا توجد فروع.');

            return;
        }

        $configs = FridgeProductConfig::query()
            ->with('product:id,name')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->where('exclude_from_barcode_sale', false)
            ->orderBy('id')
            ->take(6)
            ->get();

        if ($configs->isEmpty()) {
            $this->command?->error('لا توجد إعدادات ثلاجة.');

            return;
        }

        $codes = app(FridgeUnitBarcodeService::class);
        $today = Carbon::today()->startOfDay();
        $now = now();

        $created = 0;
        $sold = 0;

        DB::transaction(function () use ($tenant, $branches, $configs, $codes, $today, $now, &$created, &$sold) {
            foreach ($branches as $branch) {
                foreach ($configs as $index => $config) {
                    // توزيع أعمار مختلف لكل صنف
                    $plan = match ($index % 3) {
                        0 => [
                            // صنف فيه تنبيه FIFO: مخزون قديم + بيع أحدث اليوم
                            'stock' => [3 => 3, 2 => 2, 1 => 2, 0 => 3],
                            'sell_age_days' => [0, 0], // بيع وحدتين مكتودتين اليوم
                        ],
                        1 => [
                            'stock' => [3 => 2, 2 => 1, 1 => 3, 0 => 1],
                            'sell_age_days' => [1], // بيع وحدة من أمس مع وجود أقدم
                        ],
                        default => [
                            'stock' => [3 => 1, 2 => 2, 1 => 1, 0 => 2],
                            'sell_age_days' => [3], // بيع الأقدم (سلوك صحيح — بدون تنبيه إن لم يبقَ أقدم)
                        ],
                    };

                    $unitsByAge = [];
                    foreach ($plan['stock'] as $ageDays => $count) {
                        for ($i = 0; $i < $count; $i++) {
                            $codedAt = $today->copy()->subDays($ageDays)->setTime(10, 15 + $i);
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
                            $unitsByAge[$ageDays][] = $unit;
                            $created++;
                        }
                    }

                    foreach ($plan['sell_age_days'] as $offset => $ageDays) {
                        $pool = $unitsByAge[$ageDays] ?? [];
                        $unit = array_pop($pool);
                        $unitsByAge[$ageDays] = $pool;
                        if (! $unit) {
                            continue;
                        }
                        $unit->update([
                            'status' => FridgeUnitBarcode::STATUS_SOLD,
                            'sold_at' => $now->copy()->subMinutes(20 + $offset * 7),
                            'order_id' => null,
                            'order_item_id' => null,
                        ]);
                        $sold++;
                    }

                    $remaining = FridgeUnitBarcode::query()
                        ->where('branch_id', $branch->id)
                        ->where('fridge_product_config_id', $config->id)
                        ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                        ->count();

                    BranchFridgeStock::query()->updateOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'branch_id' => $branch->id,
                            'product_id' => $config->product_id,
                            'size' => $config->size ?? '',
                        ],
                        [
                            'quantity' => $remaining,
                        ]
                    );
                }
            }
        });

        $this->command?->info("تم إنشاء {$created} وحدة، وبيع {$sold} وحدة تجريبياً عبر ". $branches->count().' فرع.');
        $this->command?->info('افتح /fridge-monitor بعد منح صلاحية inventory.fridge_monitor.');
    }
}
