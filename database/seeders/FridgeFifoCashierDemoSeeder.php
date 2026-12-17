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
 * وحدات تلاجة بأعمار مختلفة لتجربة تنبيه FIFO في الكاشير (محلي).
 * php artisan db:seed --class=FridgeFifoCashierDemoSeeder
 */
class FridgeFifoCashierDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $tenant->update([
            'fridge_barcode_sale_enabled' => true,
            'fridge_fifo_cashier_alert_enabled' => true,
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

        $configs = FridgeProductConfig::query()
            ->with('product:id,name')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->where('exclude_from_barcode_sale', false)
            ->orderBy('id')
            ->take(2)
            ->get();

        if ($configs->isEmpty()) {
            $this->command?->error('لا توجد منتجات تلاجة مكودة للتجربة.');

            return;
        }

        // المنتج الأول: تنبيه FIFO مفعّل — المنتج الثاني: بدون تنبيه (للمقارنة)
        $configs->first()->update(['fifo_cashier_alert_enabled' => true]);
        if ($configs->count() > 1) {
            $configs->last()->update(['fifo_cashier_alert_enabled' => false]);
        }

        $codes = app(FridgeUnitBarcodeService::class);
        $today = Carbon::today()->startOfDay();
        $printed = [];

        DB::transaction(function () use ($tenant, $branch, $configs, $codes, $today, &$printed) {
            foreach ($configs as $configIndex => $config) {
                // امسح وحدات تجريبية سابقة لنفس المنتج/الفرع عشان التجربة تبقى واضحة
                FridgeUnitBarcode::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('branch_id', $branch->id)
                    ->where('fridge_product_config_id', $config->id)
                    ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                    ->where('unit_code', 'like', 'FIFODEMO%')
                    ->delete();

                $agePlan = [
                    // أقدم → أحدث
                    4 => 2, // قبل 4 أيام
                    2 => 2, // قبل يومين
                    0 => 2, // اليوم (أحدث — امسح دي عشان يطلع التنبيه)
                ];

                foreach ($agePlan as $ageDays => $count) {
                    for ($i = 0; $i < $count; $i++) {
                        $codedAt = $today->copy()->subDays($ageDays)->setTime(9, 30 + $i);
                        $suffix = strtoupper(substr(md5($config->id.'-'.$ageDays.'-'.$i.'-'.microtime(true)), 0, 8));
                        $unitCode = 'FIFODEMO'.$suffix;
                        $short = $codes->generateShortCode((int) $branch->id);

                        $unit = FridgeUnitBarcode::create([
                            'tenant_id' => $tenant->id,
                            'fridge_pending_label_id' => null,
                            'fridge_product_config_id' => $config->id,
                            'product_id' => $config->product_id,
                            'size' => $config->size ?? '',
                            'unit_code' => $unitCode,
                            'short_code' => $short,
                            'coded_at' => $codedAt,
                            'printed_at' => $codedAt,
                            'status' => FridgeUnitBarcode::STATUS_IN_STOCK,
                            'branch_id' => $branch->id,
                        ]);

                        $printed[] = [
                            'product' => $config->product?->name ?? ('#'.$config->product_id),
                            'size' => $config->size ?: '—',
                            'fifo' => $configIndex === 0 ? 'نعم' : 'لا',
                            'age_days' => $ageDays,
                            'coded_at' => $codedAt->toDateString(),
                            'short_code' => $unit->short_code,
                            'unit_code' => $unit->unit_code,
                            'newer' => $ageDays === 0,
                        ];
                    }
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
                    ['quantity' => $remaining]
                );
            }
        });

        $this->command?->info("فرع التجربة: #{$branch->id} {$branch->name}");
        $this->command?->info('امسح من الكاشير كود وحدة «أحدث» (اليوم) للمنتج اللي FIFO=نعم — المفروض يظهر تنبيه بوجود أقدم.');
        $this->command?->newLine();
        $this->command?->table(
            ['المنتج', 'مقاس', 'FIFO', 'العمر (يوم)', 'تاريخ التكويد', 'كود قصير', 'أحدث؟'],
            collect($printed)->map(fn (array $row) => [
                $row['product'],
                $row['size'],
                $row['fifo'],
                $row['age_days'],
                $row['coded_at'],
                $row['short_code'],
                $row['newer'] ? '← امسح دي' : '',
            ])->all()
        );
    }
}
