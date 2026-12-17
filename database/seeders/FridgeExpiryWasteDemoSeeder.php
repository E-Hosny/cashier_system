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
 * بيانات محلية لتجربة هالك المنتهي في الكاشير.
 * php artisan db:seed --class=FridgeExpiryWasteDemoSeeder
 */
class FridgeExpiryWasteDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $tenant->update([
            'fridge_barcode_sale_enabled' => true,
            'fridge_expiry_waste_enabled' => true,
            'fridge_waste_enabled' => true,
        ]);

        $branch = Branch::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if (! $branch) {
            $this->command?->error('لا يوجد فرع نشط.');

            return;
        }

        $config = FridgeProductConfig::query()
            ->with('product:id,name')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->where('exclude_from_barcode_sale', false)
            ->orderBy('id')
            ->first();

        if (! $config) {
            $this->command?->error('لا يوجد منتج تلاجة مكود.');

            return;
        }

        $config->update(['shelf_life_days' => 2]);

        $codes = app(FridgeUnitBarcodeService::class);
        $today = Carbon::today()->startOfDay();
        $printed = [];

        DB::transaction(function () use ($tenant, $branch, $config, $codes, $today, &$printed) {
            FridgeUnitBarcode::query()
                ->where('tenant_id', $tenant->id)
                ->where('branch_id', $branch->id)
                ->where('fridge_product_config_id', $config->id)
                ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                ->where('unit_code', 'like', 'FU%')
                ->where('waste_note', 'demo-expiry')
                ->delete();

            // صلاحية 2 يوم → عمر 2 و 3 أيام = منتهي، عمر 0 و 1 = سليم
            $plan = [
                3 => 2, // منتهي
                2 => 2, // منتهي (حد الصلاحية)
                1 => 1, // سليم
                0 => 1, // سليم
            ];

            foreach ($plan as $ageDays => $count) {
                for ($i = 0; $i < $count; $i++) {
                    $codedAt = $today->copy()->subDays($ageDays)->setTime(8, 10 + $i);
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
                        'waste_note' => null,
                    ]);

                    $expired = $ageDays >= 2;
                    $printed[] = [
                        'product' => $config->product?->name,
                        'age' => $ageDays,
                        'coded_at' => $codedAt->toDateString(),
                        'short' => $unit->short_code,
                        'expired' => $expired ? 'منتهي ← امسح' : 'سليم',
                    ];
                }
            }

            // علّم الوحدات التجريبية بـ note فارغ — لا نستخدم waste_note على in_stock عادة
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
                ['quantity' => $remaining]
            );
        });

        $this->command?->info("فرع: #{$branch->id} {$branch->name}");
        $this->command?->info("منتج: {$config->product?->name} — صلاحية 2 يوم");
        $this->command?->info('افتح /cashier — المفروض يظهر مودال إجباري للوحدات المنتهية فقط.');
        $this->command?->table(
            ['المنتج', 'العمر', 'التكويد', 'كود قصير', 'الحالة'],
            collect($printed)->map(fn ($r) => [
                $r['product'],
                $r['age'],
                $r['coded_at'],
                $r['short'],
                $r['expired'],
            ])->all()
        );
    }
}
