<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchFridgeStock;
use App\Models\Category;
use App\Models\Employee;
use App\Models\FridgePendingLabel;
use App\Models\FridgePendingLabelItem;
use App\Models\FridgeProductConfig;
use App\Models\Product;
use App\Models\FridgeUnitBarcode;
use App\Models\OrderItem;
use App\Models\Tenant;
use App\Models\FridgeStockAlertRecipient;
use App\Models\User;
use App\Services\FridgeInventoryService;
use App\Services\FridgeStockAlertService;
use App\Services\FridgeUnitBarcodeService;
use App\Services\FridgeWasteService;
use NotificationChannels\WebPush\PushSubscription;
use App\Services\PendingLabelReceiveService;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\RedirectResponse;

class FridgeController extends Controller
{
    public function __construct(
        private FridgeInventoryService $fridgeService,
        private FridgeUnitBarcodeService $unitBarcodeService
    ) {}

    private function requireHubRoles(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->canAny(['inventory.fridge_manage', 'inventory.manage'])) {
            abort(403);
        }
    }

    private function isCentralHub(): bool
    {
        return auth()->user()?->canAny(['inventory.fridge_manage', 'inventory.manage']) && ! BranchContext::hasBranch();
    }

    private function generateFridgeLabelCode(): string
    {
        // Keep barcode short for reliable scanner reading on small stickers.
        for ($i = 0; $i < 10; $i++) {
            $code = 'FR'.strtoupper(Str::random(8));
            $exists = FridgePendingLabel::query()->where('label_code', $code)->exists();
            if (! $exists) {
                return $code;
            }
        }

        return 'FR'.strtoupper(Str::random(12));
    }

    /**
     * @param  array{mode?: string, date?: string|null, from?: string|null, to?: string|null}  $salesFilters
     * @return array<string, mixed>
     */
    public static function buildIndexPayload(?int $branchId = null, array $salesFilters = []): array
    {
        $fridgeService = app(FridgeInventoryService::class);
        $pendingSums = self::pendingUnitsByConfigId();
        $salesPeriod = self::resolveSalesPeriod($salesFilters);

        $allConfigs = FridgeProductConfig::query()
            ->with(['product:id,name,size_variants,type', 'ingredientRules.rawMaterial:id,name,consume_unit'])
            ->orderBy('id')
            ->get();
        $recipeByConfig = $fridgeService->recipeIngredientsForConfigs($allConfigs);

        $mapConfig = function (FridgeProductConfig $c) use ($fridgeService, $pendingSums, $recipeByConfig) {
            $variants = $c->product?->size_variants ?? [];
            $sizeLabel = $c->size !== '' ? $c->size : (count($variants) ? null : '—');

            return [
                'id' => $c->id,
                'product_id' => $c->product_id,
                'product_name' => $c->product?->name ?? '—',
                'size' => $c->size,
                'size_label' => $sizeLabel,
                'deduct_on_sale' => $c->deduct_on_sale,
                'is_active' => (bool) $c->is_active,
                'exclude_from_closing_count' => (bool) $c->exclude_from_closing_count,
                'exclude_from_barcode_sale' => (bool) $c->exclude_from_barcode_sale,
                'fifo_cashier_alert_enabled' => (bool) ($c->fifo_cashier_alert_enabled ?? true),
                'shelf_life_days' => $c->shelf_life_days !== null ? (int) $c->shelf_life_days : null,
                'stock_alert_qty' => $c->stock_alert_qty !== null ? (float) $c->stock_alert_qty : null,
                'ingredient_rules' => $c->ingredientRules->map(fn ($r) => [
                    'raw_material_id' => $r->raw_material_id,
                    'name' => $r->rawMaterial?->name,
                    'deduct_on_sale' => $r->deduct_on_sale,
                    'show_on_coding' => (bool) $r->show_on_coding,
                ])->values()->all(),
                'recipe_ingredients' => $recipeByConfig[(int) $c->id] ?? [],
                'sale_ingredients' => $fridgeService->saleIngredientsForDisplay($c),
                'pending_units' => (float) ($pendingSums[$c->id] ?? 0),
                'sales_by_branch' => [],
                'sales_total' => 0.0,
                'sales_avg_daily' => 0.0,
                'waste_total' => 0.0,
                'waste_avg_daily' => 0.0,
                'coded_total' => 0.0,
                'coded_avg_daily' => 0.0,
            ];
        };

        $configs = $allConfigs->where('is_active', true)->values()->map($mapConfig);
        $archivedConfigs = $allConfigs->where('is_active', false)->values()->map($mapConfig);

        $periodPairs = $configs->map(fn (array $c) => [
            'product_id' => (int) $c['product_id'],
            'size' => (string) ($c['size'] ?? ''),
        ])->all();
        $salesRows = self::salesTotalsForPeriod(
            $periodPairs,
            $salesPeriod['start'],
            $salesPeriod['end'],
            $branchId
        );
        $wasteRows = self::wasteTotalsForPeriod(
            $periodPairs,
            $salesPeriod['start'],
            $salesPeriod['end'],
            $branchId
        );
        $codedRows = self::codedTotalsForPeriod(
            $periodPairs,
            $salesPeriod['start'],
            $salesPeriod['end'],
            $branchId
        );
        $branchNames = Branch::query()->orderBy('name')->pluck('name', 'id');
        $tenant = auth()->user()?->tenant;
        $wasteService = app(FridgeWasteService::class);
        $groupStockRows = function ($query): Collection {
            return $query
                ->selectRaw('product_id, COALESCE(size, "") as size, branch_id, COUNT(*) as qty')
                ->groupBy('product_id', DB::raw('COALESCE(size, "")'), 'branch_id')
                ->get()
                ->groupBy(fn ($row) => ((int) $row->product_id).'|'.(string) $row->size)
                ->map(fn (Collection $rows) => $rows->mapWithKeys(
                    fn ($row) => [(int) $row->branch_id => (float) $row->qty]
                ));
        };

        // نفس مصدر مراقبة التلاجة: وحدات in_stock
        // مع تفعيل هالك المنتهي: stock = صافي، expired = المنتهي
        $makeStockQuery = fn () => FridgeUnitBarcode::query()
            ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK);
        $useNetStock = $wasteService->usesNetNonExpiredStock($tenant);

        if ($useNetStock) {
            $netQuery = $makeStockQuery();
            $wasteService->constrainQueryToNonExpiredStock($netQuery);
            $stockByProductSize = $groupStockRows($netQuery);

            $expiredQuery = $makeStockQuery();
            $wasteService->constrainQueryToExpiredStock($expiredQuery);
            $expiredByProductSize = $groupStockRows($expiredQuery);
        } else {
            $stockByProductSize = $groupStockRows($makeStockQuery());
            $expiredByProductSize = collect();
        }
        $days = max(1, (int) $salesPeriod['days']);

        $configs = $configs->map(function (array $cfg) use ($salesRows, $wasteRows, $codedRows, $branchNames, $stockByProductSize, $expiredByProductSize, $days, $branchId) {
            return self::attachSalesStats($cfg, $salesRows, $wasteRows, $codedRows, $branchNames, $stockByProductSize, $expiredByProductSize, $days, $branchId);
        });
        $archivedConfigs = $archivedConfigs->map(function (array $cfg) use ($salesRows, $wasteRows, $codedRows, $branchNames, $stockByProductSize, $expiredByProductSize, $days, $branchId) {
            return self::attachSalesStats($cfg, $salesRows, $wasteRows, $codedRows, $branchNames, $stockByProductSize, $expiredByProductSize, $days, $branchId);
        });

        $categories = Category::forProducts()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
            ]);

        $finishedProducts = Product::query()
            ->where('type', 'finished')
            ->published()
            ->orderBy('name')
            ->get(['id', 'name', 'category_id', 'size_variants'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'category_id' => $p->category_id,
                'sizes' => collect($p->size_variants ?? [])->pluck('size')->filter()->values()->all(),
            ]);

        $stocks = [];
        $stocksByBranch = [];

        $tenantId = (int) (auth()->user()?->tenant_id ?? 0);
        $barcodeSaleEnabled = $tenantId > 0
            && (bool) Tenant::query()->whereKey($tenantId)->value('fridge_barcode_sale_enabled');

        $bfsRowsForBranch = function (int $bid): Collection {
            return BranchFridgeStock::query()
                ->where('branch_id', $bid)
                ->get()
                ->keyBy(fn (BranchFridgeStock $s) => $s->product_id.'|'.($s->size ?? ''));
        };

        $qtyForConfig = function (array $cfg, int $bid, Collection $bfsRows) use ($barcodeSaleEnabled, $stockByProductSize): float {
            $key = $cfg['product_id'].'|'.($cfg['size'] ?? '');
            $usesBarcode = $barcodeSaleEnabled && empty($cfg['exclude_from_barcode_sale']);
            if ($usesBarcode) {
                return (float) ($stockByProductSize->get($key)?->get($bid) ?? 0);
            }

            return (float) ($bfsRows->get($key)?->quantity ?? 0);
        };

        if ($branchId) {
            $stockRows = $bfsRowsForBranch((int) $branchId);

            $stocks = $configs->map(function (array $cfg) use ($stockRows, $qtyForConfig, $branchId) {
                return [
                    'product_id' => $cfg['product_id'],
                    'product_name' => $cfg['product_name'],
                    'size' => $cfg['size'],
                    'quantity' => $qtyForConfig($cfg, (int) $branchId, $stockRows),
                ];
            })->values()->all();
        } else {
            // كل منتجات التلاجة النشطة في كل فرع — حتى لو الكمية صفر أو سالبة
            $branches = Branch::query()->orderBy('name')->get(['id', 'name']);
            $grouped = BranchFridgeStock::query()
                ->get()
                ->groupBy('branch_id');

            $stocksByBranch = $branches->map(function (Branch $branch) use ($grouped, $configs, $qtyForConfig) {
                $stockRows = ($grouped[$branch->id] ?? collect())
                    ->keyBy(fn (BranchFridgeStock $s) => $s->product_id.'|'.($s->size ?? ''));

                $items = $configs
                    ->map(function (array $cfg) use ($stockRows, $qtyForConfig, $branch) {
                        return [
                            'config_id' => $cfg['id'],
                            'product_id' => $cfg['product_id'],
                            'product_name' => $cfg['product_name'],
                            'size' => $cfg['size'],
                            'quantity' => $qtyForConfig($cfg, (int) $branch->id, $stockRows),
                        ];
                    })
                    ->sortBy('product_name', SORT_NATURAL | SORT_FLAG_CASE)
                    ->values()
                    ->all();

                return [
                    'branch_id' => $branch->id,
                    'branch_name' => $branch->name,
                    'items' => $items,
                    'total_units' => round(collect($items)->sum('quantity'), 2),
                ];
            })->values()->all();
        }

        return [
            'configs' => $configs->values()->all(),
            'archivedConfigs' => $archivedConfigs->values()->all(),
            'categories' => $categories->values()->all(),
            'finishedProducts' => $finishedProducts->values()->all(),
            'stocks' => $stocks,
            'stocksByBranch' => $stocksByBranch,
            'sales_period' => [
                'mode' => $salesPeriod['mode'],
                'date' => $salesPeriod['date'],
                'from' => $salesPeriod['from'],
                'to' => $salesPeriod['to'],
                'days' => $days,
                'label' => $salesPeriod['label'],
            ],
            'stock_alert_users' => self::stockAlertUsersPayload($tenantId),
            'stock_alert_recipient_ids' => self::stockAlertRecipientIds($tenantId),
            'web_push_enabled' => $tenantId > 0 && (bool) Tenant::query()->whereKey($tenantId)->value('web_push_enabled'),
        ];
    }

    /**
     * @return list<array{id: int, name: string, email: string, device_count: int}>
     */
    private static function stockAlertUsersPayload(int $tenantId): array
    {
        $user = auth()->user();
        if ($tenantId <= 0 || ! $user || ! $user->canAny(['inventory.fridge_manage', 'inventory.manage'])) {
            return [];
        }

        $counts = PushSubscription::query()
            ->where('subscribable_type', (new User)->getMorphClass())
            ->whereIn('subscribable_id', User::query()->where('tenant_id', $tenantId)->select('id'))
            ->selectRaw('subscribable_id, COUNT(*) as device_count')
            ->groupBy('subscribable_id')
            ->pluck('device_count', 'subscribable_id');

        if ($counts->isEmpty()) {
            return [];
        }

        return User::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u) => [
                'id' => (int) $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'device_count' => (int) ($counts[$u->id] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private static function stockAlertRecipientIds(int $tenantId): array
    {
        $user = auth()->user();
        if ($tenantId <= 0 || ! $user || ! $user->canAny(['inventory.fridge_manage', 'inventory.manage'])) {
            return [];
        }

        return FridgeStockAlertRecipient::query()
            ->where('tenant_id', $tenantId)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param  array{mode?: string, date?: string|null, from?: string|null, to?: string|null}  $filters
     * @return array{mode: string, date: ?string, from: string, to: string, start: Carbon, end: Carbon, days: int, label: string}
     */
    private static function resolveSalesPeriod(array $filters): array
    {
        $mode = (string) ($filters['mode'] ?? 'week');
        if (! in_array($mode, ['week', 'yesterday', 'day', 'range'], true)) {
            $mode = 'week';
        }

        if ($mode === 'yesterday') {
            $date = Carbon::parse(Employee::businessDayAnchorFromNow())->subDay()->toDateString();
            [$start, $end] = Employee::businessDayBoundsForAnchor($date);

            return [
                'mode' => 'yesterday',
                'date' => $date,
                'from' => $date,
                'to' => $date,
                'start' => $start,
                'end' => $end,
                'days' => 1,
                'label' => 'أمس ('.$date.')',
            ];
        }

        if ($mode === 'day') {
            $date = (string) ($filters['date'] ?? Employee::businessDayAnchorFromNow());
            try {
                [$start, $end] = Employee::businessDayBoundsForAnchor($date);
            } catch (\Throwable) {
                $date = Employee::businessDayAnchorFromNow();
                [$start, $end] = Employee::businessDayBoundsForAnchor($date);
            }

            return [
                'mode' => 'day',
                'date' => $date,
                'from' => $date,
                'to' => $date,
                'start' => $start,
                'end' => $end,
                'days' => 1,
                'label' => 'يوم '.$date,
            ];
        }

        if ($mode === 'range') {
            $from = (string) ($filters['from'] ?? '');
            $to = (string) ($filters['to'] ?? '');
            try {
                $fromC = Carbon::parse($from)->startOfDay();
                $toC = Carbon::parse($to)->startOfDay();
            } catch (\Throwable) {
                $mode = 'week';
                $from = '';
                $to = '';
            }

            if ($mode === 'range' && $from !== '' && $to !== '') {
                if ($toC->lt($fromC)) {
                    [$fromC, $toC] = [$toC, $fromC];
                    [$from, $to] = [$to, $from];
                }
                $start = $fromC->copy()->setTime(7, 0, 0);
                $end = $toC->copy()->addDay()->setTime(7, 0, 0);
                $days = max(1, $fromC->diffInDays($toC) + 1);

                return [
                    'mode' => 'range',
                    'date' => null,
                    'from' => $fromC->toDateString(),
                    'to' => $toC->toDateString(),
                    'start' => $start,
                    'end' => $end,
                    'days' => $days,
                    'label' => 'من '.$fromC->toDateString().' إلى '.$toC->toDateString(),
                ];
            }
        }

        $today = Employee::businessDayAnchorFromNow();
        $endAnchor = Carbon::parse($today);
        $startAnchor = $endAnchor->copy()->subDays(6);
        $start = $startAnchor->copy()->setTime(7, 0, 0);
        $end = $endAnchor->copy()->addDay()->setTime(7, 0, 0);

        return [
            'mode' => 'week',
            'date' => null,
            'from' => $startAnchor->toDateString(),
            'to' => $endAnchor->toDateString(),
            'start' => $start,
            'end' => $end,
            'days' => 7,
            'label' => 'آخر 7 أيام ('.$startAnchor->toDateString().' → '.$endAnchor->toDateString().')',
        ];
    }

    /**
     * @param  list<array{product_id: int, size: string}>  $pairs
     * @return Collection<string, Collection<int, float>> keyed by "product_id|size" then branch_id => qty
     */
    private static function salesTotalsForPeriod(array $pairs, Carbon $start, Carbon $end, ?int $branchId): Collection
    {
        $pairs = collect($pairs)
            ->unique(fn (array $p) => $p['product_id'].'|'.$p['size'])
            ->values();

        if ($pairs->isEmpty()) {
            return collect();
        }

        $productIds = $pairs->pluck('product_id')->unique()->values()->all();

        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('order_items.product_id', $productIds)
            ->where('orders.status', 'completed')
            ->whereBetween('orders.created_at', [$start, $end])
            ->when($branchId, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->selectRaw('order_items.product_id, COALESCE(order_items.size, "") as size, orders.branch_id, SUM(order_items.quantity) as total_qty')
            ->groupBy('order_items.product_id', DB::raw('COALESCE(order_items.size, "")'), 'orders.branch_id')
            ->get();

        $wanted = $pairs->mapWithKeys(fn (array $p) => [$p['product_id'].'|'.$p['size'] => true]);

        $grouped = collect();
        foreach ($rows as $row) {
            $key = ((int) $row->product_id).'|'.(string) $row->size;
            if (! $wanted->has($key)) {
                continue;
            }
            if (! $grouped->has($key)) {
                $grouped[$key] = collect();
            }
            $grouped[$key][(int) $row->branch_id] = (float) $row->total_qty;
        }

        return $grouped;
    }

    /**
     * @param  list<array{product_id: int, size: string}>  $pairs
     * @return Collection<string, Collection<int, float>> keyed by "product_id|size" then branch_id => qty
     */
    private static function wasteTotalsForPeriod(array $pairs, Carbon $start, Carbon $end, ?int $branchId): Collection
    {
        return self::unitTotalsForPeriod(
            $pairs,
            $start,
            $end,
            $branchId,
            'wasted_at',
            FridgeUnitBarcode::STATUS_WASTED
        );
    }

    /**
     * متوسط/إجمالي وحدات التكويد (الإرسال) في الفترة حسب coded_at.
     *
     * @param  list<array{product_id: int, size: string}>  $pairs
     * @return Collection<string, Collection<int, float>> keyed by "product_id|size" then branch_id => qty
     */
    private static function codedTotalsForPeriod(array $pairs, Carbon $start, Carbon $end, ?int $branchId): Collection
    {
        return self::unitTotalsForPeriod(
            $pairs,
            $start,
            $end,
            $branchId,
            'coded_at',
            null
        );
    }

    /**
     * @param  list<array{product_id: int, size: string}>  $pairs
     * @param  string|null  $status  null = كل الحالات عدا void
     * @return Collection<string, Collection<int, float>>
     */
    private static function unitTotalsForPeriod(
        array $pairs,
        Carbon $start,
        Carbon $end,
        ?int $branchId,
        string $dateColumn,
        ?string $status
    ): Collection {
        $pairs = collect($pairs)
            ->unique(fn (array $p) => $p['product_id'].'|'.$p['size'])
            ->values();

        if ($pairs->isEmpty()) {
            return collect();
        }

        $productIds = $pairs->pluck('product_id')->unique()->values()->all();

        $rows = FridgeUnitBarcode::query()
            ->whereIn('product_id', $productIds)
            ->whereNotNull($dateColumn)
            ->whereBetween($dateColumn, [$start, $end])
            ->when(
                $status !== null,
                fn ($q) => $q->where('status', $status),
                fn ($q) => $q->where('status', '!=', FridgeUnitBarcode::STATUS_VOID)
            )
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('product_id, COALESCE(size, "") as size, branch_id, COUNT(*) as total_qty')
            ->groupBy('product_id', DB::raw('COALESCE(size, "")'), 'branch_id')
            ->get();

        $wanted = $pairs->mapWithKeys(fn (array $p) => [$p['product_id'].'|'.$p['size'] => true]);

        $grouped = collect();
        foreach ($rows as $row) {
            $key = ((int) $row->product_id).'|'.(string) $row->size;
            if (! $wanted->has($key)) {
                continue;
            }
            if (! $grouped->has($key)) {
                $grouped[$key] = collect();
            }
            $grouped[$key][(int) $row->branch_id] = (float) $row->total_qty;
        }

        return $grouped;
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  Collection<string, Collection<int, float>>  $salesRows
     * @param  Collection<string, Collection<int, float>>  $wasteRows
     * @param  Collection<string, Collection<int, float>>  $codedRows
     * @param  Collection<int, string>  $branchNames
     * @param  Collection<string, Collection<int, float>>  $stockByProductSize
     * @param  Collection<string, Collection<int, float>>  $expiredByProductSize
     * @return array<string, mixed>
     */
    private static function attachSalesStats(
        array $cfg,
        Collection $salesRows,
        Collection $wasteRows,
        Collection $codedRows,
        Collection $branchNames,
        Collection $stockByProductSize,
        Collection $expiredByProductSize,
        int $days,
        ?int $branchId
    ): array {
        $key = ((int) $cfg['product_id']).'|'.(string) ($cfg['size'] ?? '');
        $byBranch = $salesRows->get($key, collect());
        $wasteByBranch = $wasteRows->get($key, collect());
        $codedByBranch = $codedRows->get($key, collect());
        $stockByBranch = $stockByProductSize->get($key, collect());
        $expiredByBranch = $expiredByProductSize->get($key, collect());

        $branchIds = $branchId
            ? collect([(int) $branchId])
            : $branchNames->keys()->map(fn ($id) => (int) $id)->values();

        $salesByBranch = $branchIds
            ->map(function (int $bid) use ($byBranch, $wasteByBranch, $codedByBranch, $stockByBranch, $expiredByBranch, $branchNames, $days) {
                $total = (float) ($byBranch[$bid] ?? 0);
                $wasteTotal = (float) ($wasteByBranch[$bid] ?? 0);
                $codedTotal = (float) ($codedByBranch[$bid] ?? 0);
                $stock = (float) ($stockByBranch[$bid] ?? 0);
                $expired = (float) ($expiredByBranch[$bid] ?? 0);

                return [
                    'branch_id' => $bid,
                    'branch_name' => (string) ($branchNames[$bid] ?? ('فرع #'.$bid)),
                    'total' => round($total, 2),
                    'avg_daily' => round($total / max(1, $days), 2),
                    'waste_total' => round($wasteTotal, 2),
                    'waste_avg_daily' => round($wasteTotal / max(1, $days), 2),
                    'coded_total' => round($codedTotal, 2),
                    'coded_avg_daily' => round($codedTotal / max(1, $days), 2),
                    'stock_qty' => round($stock, 2),
                    'expired_qty' => round($expired, 2),
                ];
            })
            ->filter(fn (array $row) => $row['avg_daily'] > 0
                || $row['waste_avg_daily'] > 0
                || $row['coded_avg_daily'] > 0
                || abs($row['stock_qty']) > 0.0001
                || abs($row['expired_qty']) > 0.0001)
            ->sortBy('branch_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        $total = round(collect($salesByBranch)->sum('total'), 2);
        $avg = round($total / max(1, $days), 2);
        $wasteTotal = round(collect($salesByBranch)->sum('waste_total'), 2);
        $wasteAvg = round($wasteTotal / max(1, $days), 2);
        $codedTotal = round(collect($salesByBranch)->sum('coded_total'), 2);
        $codedAvg = round($codedTotal / max(1, $days), 2);
        $stockQty = round(collect($salesByBranch)->sum('stock_qty'), 2);
        $expiredQty = round(collect($salesByBranch)->sum('expired_qty'), 2);

        if ($branchId) {
            $match = collect($salesByBranch)->firstWhere('branch_id', $branchId);
            $total = (float) ($match['total'] ?? 0);
            $avg = (float) ($match['avg_daily'] ?? 0);
            $wasteTotal = (float) ($match['waste_total'] ?? ($wasteByBranch[(int) $branchId] ?? 0));
            $wasteAvg = (float) ($match['waste_avg_daily'] ?? round($wasteTotal / max(1, $days), 2));
            $codedTotal = (float) ($match['coded_total'] ?? ($codedByBranch[(int) $branchId] ?? 0));
            $codedAvg = (float) ($match['coded_avg_daily'] ?? round($codedTotal / max(1, $days), 2));
            $stockQty = (float) ($match['stock_qty'] ?? ($stockByBranch[(int) $branchId] ?? 0));
            $expiredQty = (float) ($match['expired_qty'] ?? ($expiredByBranch[(int) $branchId] ?? 0));
            $salesByBranch = $match ? [$match] : [[
                'branch_id' => (int) $branchId,
                'branch_name' => (string) ($branchNames[(int) $branchId] ?? ('فرع #'.$branchId)),
                'total' => 0.0,
                'avg_daily' => 0.0,
                'waste_total' => round($wasteTotal, 2),
                'waste_avg_daily' => round($wasteAvg, 2),
                'coded_total' => round($codedTotal, 2),
                'coded_avg_daily' => round($codedAvg, 2),
                'stock_qty' => round($stockQty, 2),
                'expired_qty' => round($expiredQty, 2),
            ]];
        }

        $cfg['sales_by_branch'] = $salesByBranch;
        $cfg['sales_total'] = $total;
        $cfg['sales_avg_daily'] = $avg;
        $cfg['waste_total'] = $wasteTotal;
        $cfg['waste_avg_daily'] = $wasteAvg;
        $cfg['coded_total'] = $codedTotal;
        $cfg['coded_avg_daily'] = $codedAvg;
        $cfg['stock_qty'] = $stockQty;
        $cfg['expired_qty'] = $expiredQty;

        return $cfg;
    }

    public function storeConfig(Request $request): RedirectResponse
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }

        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'size' => 'nullable|string|max:64',
            'deduct_on_sale' => 'required|in:none,all,custom',
            'ingredient_rules' => 'nullable|array',
            'ingredient_rules.*.raw_material_id' => 'required|integer',
            'ingredient_rules.*.deduct_on_sale' => 'boolean',
            'ingredient_rules.*.show_on_coding' => 'boolean',
        ]);

        $product = Product::query()->where('type', 'finished')->findOrFail($data['product_id']);
        $size = (string) ($data['size'] ?? '');

        $activeExists = FridgeProductConfig::query()
            ->where('product_id', $product->id)
            ->where('size', $size)
            ->where('is_active', true)
            ->exists();
        if ($activeExists) {
            return back()->withErrors(['product_id' => 'هذا المنتج والمقاس مُعرَّفان مسبقاً للتلاجة.']);
        }

        $archived = FridgeProductConfig::query()
            ->where('product_id', $product->id)
            ->where('size', $size)
            ->where('is_active', false)
            ->first();

        if ($archived) {
            $archived->update([
                'deduct_on_pull' => FridgeProductConfig::MODE_NONE,
                'deduct_on_sale' => $data['deduct_on_sale'],
                'is_active' => true,
            ]);
            $archived->ingredientRules()->delete();
            $config = $archived;
        } else {
            $config = FridgeProductConfig::create([
                'product_id' => $product->id,
                'size' => $size,
                'deduct_on_pull' => FridgeProductConfig::MODE_NONE,
                'deduct_on_sale' => $data['deduct_on_sale'],
                'is_active' => true,
            ]);
        }

        $this->fridgeService->syncIngredientRules($config, $this->saleRulesFromRequest($data['ingredient_rules'] ?? [], $data['deduct_on_sale']));

        return back()->with('success', $archived ? 'تمت استعادة منتج التلاجة من الأرشيف وتفعيله.' : 'تمت إضافة منتج التلاجة.');
    }

    public function updateConfig(Request $request, FridgeProductConfig $config): RedirectResponse
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }

        $data = $request->validate([
            'deduct_on_sale' => 'required|in:none,all,custom',
            'ingredient_rules' => 'nullable|array',
            'ingredient_rules.*.raw_material_id' => 'required|integer',
            'ingredient_rules.*.deduct_on_sale' => 'boolean',
            'ingredient_rules.*.show_on_coding' => 'boolean',
        ]);

        $config->update([
            'deduct_on_pull' => FridgeProductConfig::MODE_NONE,
            'deduct_on_sale' => $data['deduct_on_sale'],
        ]);

        $this->fridgeService->syncIngredientRules($config, $this->saleRulesFromRequest($data['ingredient_rules'] ?? [], $data['deduct_on_sale']));

        return back()->with('success', 'تم تحديث إعدادات منتج التلاجة.');
    }

    public function updateBranchStock(Request $request, Branch $branch, FridgeProductConfig $config): RedirectResponse
    {
        $user = auth()->user();
        if (! $user || ! $user->can('inventory.manage')) {
            abort(403);
        }
        if (! $this->isCentralHub()) {
            return redirect()->route('admin.raw-materials.index', ['tab' => 'fridge'])
                ->with('error', 'تعديل مخزون تلاجة الفرع متاح من العرض المركزي فقط.');
        }

        $tenant = $user->tenant;
        if ($this->unitBarcodeService->configRequiresUnitBarcode($config, $tenant)) {
            return redirect()->route('admin.raw-materials.index', [
                'tab' => 'fridge',
                'view_scope' => (string) $branch->id,
            ])->with('error', 'هذا المنتج يُدار بباركود الوحدات — المخزون يُحدَّث تلقائيًا من الأكواد ولا يُعدَّل يدويًا.');
        }

        $data = $request->validate([
            'quantity' => 'required|numeric',
        ]);

        $newQuantity = (float) $data['quantity'];

        BranchFridgeStock::query()->updateOrCreate(
            [
                'branch_id' => $branch->id,
                'product_id' => $config->product_id,
                'size' => $config->size ?? '',
            ],
            [
                'tenant_id' => $config->tenant_id ?? $user->tenant_id,
                'quantity' => $newQuantity,
            ]
        );

        app(FridgeStockAlertService::class)->scheduleProductCheck(
            (int) ($config->tenant_id ?? $user->tenant_id),
            (int) $branch->id,
            (int) $config->product_id,
            (string) ($config->size ?? '')
        );

        return redirect()->route('admin.raw-materials.index', [
            'tab' => 'fridge',
            'view_scope' => (string) $branch->id,
        ])->with('success', 'تم تحديث مخزون التلاجة في الفرع.');
    }

    public function archiveConfig(FridgeProductConfig $config): RedirectResponse
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }

        if (! $config->is_active) {
            return back()->with('success', 'المنتج مؤرشف مسبقاً.');
        }

        $hasPending = FridgePendingLabel::query()
            ->where('fridge_product_config_id', $config->id)
            ->where('status', FridgePendingLabel::STATUS_PENDING)
            ->exists();
        if ($hasPending) {
            return back()->withErrors(['fridge' => 'لا يمكن الأرشفة: توجد ملصقات بانتظار السحب.']);
        }

        $config->update(['is_active' => false]);

        return back()->with('success', 'تم أرشفة منتج التلاجة. لن يظهر في المخزون أو الكاشير.');
    }

    public function restoreConfig(FridgeProductConfig $config): RedirectResponse
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }

        if ($config->is_active) {
            return back()->with('success', 'المنتج مفعّل مسبقاً.');
        }

        $config->update(['is_active' => true]);

        return back()->with('success', 'تمت استعادة منتج التلاجة من الأرشيف.');
    }

    public function toggleClosingCountExclusion(FridgeProductConfig $config): RedirectResponse
    {
        $user = auth()->user();
        if (! $user || ! $user->can('inventory.manage')) {
            abort(403);
        }
        if (! $this->isCentralHub()) {
            abort(403);
        }
        if (! $config->is_active) {
            return back()->withErrors(['fridge' => 'لا يمكن تعديل استثناء منتج مؤرشف. استعده أولاً.']);
        }

        $config->update([
            'exclude_from_closing_count' => ! $config->exclude_from_closing_count,
        ]);

        // نظّف أي صفوف جرد تقفيلة محفوظة لهذا المنتج حتى لا تظهر لاحقاً
        if ($config->exclude_from_closing_count) {
            \App\Models\ClosingPhotoReportFridgeCount::query()
                ->where('fridge_product_config_id', $config->id)
                ->delete();
        }

        return back()->with(
            'success',
            $config->exclude_from_closing_count
                ? 'تم استثناء المنتج من جرد التلاجة في التقفيلة.'
                : 'تم إعادة إدراج المنتج في جرد التلاجة في التقفيلة.'
        );
    }

    public function toggleBarcodeSaleExclusion(FridgeProductConfig $config): RedirectResponse
    {
        $user = auth()->user();
        if (! $user || ! $user->can('inventory.manage')) {
            abort(403);
        }
        if (! $this->isCentralHub()) {
            abort(403);
        }
        if (! $config->is_active) {
            return back()->withErrors(['fridge' => 'لا يمكن تعديل استثناء منتج مؤرشف. استعده أولاً.']);
        }

        $config->update([
            'exclude_from_barcode_sale' => ! $config->exclude_from_barcode_sale,
        ]);

        if ($config->exclude_from_barcode_sale) {
            FridgeUnitBarcode::query()
                ->where('fridge_product_config_id', $config->id)
                ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK)
                ->update(['status' => FridgeUnitBarcode::STATUS_VOID]);
        }

        app(FridgeStockAlertService::class)->checkConfig($config->fresh());

        return back()->with(
            'success',
            $config->exclude_from_barcode_sale
                ? 'تم استثناء المنتج من البيع بالباركود — يمكن إضافته يدوياً من الكاشير.'
                : 'المنتج يتطلب مسح باركود الوحدة عند البيع من الكاشير.'
        );
    }

    public function toggleFifoCashierAlert(FridgeProductConfig $config): RedirectResponse
    {
        $user = auth()->user();
        if (! $user || ! $user->can('inventory.manage')) {
            abort(403);
        }
        if (! $this->isCentralHub()) {
            abort(403);
        }
        if (! $config->is_active) {
            return back()->withErrors(['fridge' => 'لا يمكن تعديل تنبيه FIFO لمنتج مؤرشف. استعده أولاً.']);
        }

        $tenant = $user->tenant;
        if (! $tenant?->fridge_fifo_cashier_alert_enabled) {
            return back()->withErrors(['fridge' => 'فعّل أولاً «إشعار الكاشير بوجود منتج أقدم» من إعدادات النظام.']);
        }

        $config->update([
            'fifo_cashier_alert_enabled' => ! $config->fifo_cashier_alert_enabled,
        ]);

        return back()->with(
            'success',
            $config->fifo_cashier_alert_enabled
                ? 'سيتم تنبيه الكاشير عند مسح وحدة أحدث لهذا المنتج ووجود وحدات أقدم.'
                : 'تم إيقاف تنبيه FIFO لهذا المنتج في الكاشير.'
        );
    }

    public function updateShelfLife(Request $request, FridgeProductConfig $config): RedirectResponse
    {
        $user = auth()->user();
        if (! $user || ! $user->can('inventory.manage')) {
            abort(403);
        }
        if (! $this->isCentralHub()) {
            abort(403);
        }
        if (! $config->is_active) {
            return back()->withErrors(['fridge' => 'لا يمكن تعديل صلاحية منتج مؤرشف. استعده أولاً.']);
        }

        $tenant = $user->tenant;
        if (! $tenant?->fridge_expiry_waste_enabled) {
            return back()->withErrors(['fridge' => 'فعّل أولاً «هالك منتجات التلاجة المنتهية الصلاحية» من إعدادات النظام.']);
        }

        $data = $request->validate([
            'shelf_life_days' => 'nullable|integer|min:1|max:90',
        ]);

        $days = array_key_exists('shelf_life_days', $data) && $data['shelf_life_days'] !== null
            ? (int) $data['shelf_life_days']
            : null;

        $config->update(['shelf_life_days' => $days]);
        app(FridgeStockAlertService::class)->checkConfig($config->fresh());

        return back()->with(
            'success',
            $days
                ? "تم تعيين صلاحية «{$config->product?->name}» إلى {$days} يوم من تاريخ التكويد."
                : 'تم إلغاء تحديد الصلاحية لهذا المنتج — بدون تتبع انتهاء.'
        );
    }

    public function updateStockAlert(Request $request, FridgeProductConfig $config): RedirectResponse
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }
        if (! $config->is_active) {
            return back()->withErrors(['fridge' => 'لا يمكن تعديل تنبيه منتج مؤرشف.']);
        }

        $data = $request->validate([
            'stock_alert_qty' => 'nullable|numeric|min:0',
        ]);

        $qty = array_key_exists('stock_alert_qty', $data) && $data['stock_alert_qty'] !== null && $data['stock_alert_qty'] !== ''
            ? (float) $data['stock_alert_qty']
            : null;

        $config->update(['stock_alert_qty' => $qty]);
        app(FridgeStockAlertService::class)->checkConfig($config->fresh());

        return back()->with(
            'success',
            $qty !== null
                ? 'تم تعيين تنبيه «'.$config->product?->name.'» عند وصول المتبقي إلى '.$qty.' أو أقل.'
                : 'تم إيقاف تنبيه الكمية لهذا المنتج.'
        );
    }

    public function updateStockAlertRecipients(Request $request): RedirectResponse
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }

        $tenantId = (int) auth()->user()->tenant_id;
        $data = $request->validate([
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer',
        ]);

        $allowedIds = User::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', PushSubscription::query()
                ->where('subscribable_type', (new User)->getMorphClass())
                ->whereIn('subscribable_id', User::query()->where('tenant_id', $tenantId)->select('id'))
                ->select('subscribable_id'))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $selected = collect($data['user_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->filter(fn (int $id) => in_array($id, $allowedIds, true))
            ->values();

        FridgeStockAlertRecipient::query()->where('tenant_id', $tenantId)->delete();
        foreach ($selected as $userId) {
            FridgeStockAlertRecipient::query()->create([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
            ]);
        }

        app(FridgeStockAlertService::class)->checkTenant($tenantId);

        return back()->with('success', 'تم حفظ مستلمي تنبيه كمية التلاجة.');
    }

    public function destroyConfig(FridgeProductConfig $config): RedirectResponse
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }

        if ($config->is_active) {
            return back()->withErrors(['fridge' => 'أرشف المنتج أولاً قبل الحذف النهائي.']);
        }

        $hasPending = FridgePendingLabel::query()
            ->where('fridge_product_config_id', $config->id)
            ->where('status', FridgePendingLabel::STATUS_PENDING)
            ->exists();
        if ($hasPending) {
            return back()->withErrors(['fridge' => 'لا يمكن الحذف: توجد ملصقات بانتظار السحب.']);
        }

        $config->delete();

        return back()->with('success', 'تم حذف منتج التلاجة نهائياً من الأرشيف.');
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array{deduct_on_pull: bool, deduct_on_sale: bool, show_on_coding: bool}>
     */
    private function saleRulesFromRequest(array $rows, string $deductMode): array
    {
        $rules = [];
        foreach ($rows as $rule) {
            $deductOnSale = $deductMode === FridgeProductConfig::MODE_CUSTOM && (bool) ($rule['deduct_on_sale'] ?? false);
            $showOnCoding = (bool) ($rule['show_on_coding'] ?? false);
            if (! $deductOnSale && ! $showOnCoding) {
                continue;
            }
            $rules[(int) $rule['raw_material_id']] = [
                'deduct_on_pull' => false,
                'deduct_on_sale' => $deductOnSale,
                'show_on_coding' => $showOnCoding,
            ];
        }

        return $rules;
    }

    public function productIngredients(Request $request): JsonResponse
    {
        $this->requireHubRoles();

        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'size' => 'nullable|string|max:64',
        ]);

        $rows = DB::table('ingredients')
            ->join('products', 'products.id', '=', 'ingredients.raw_material_id')
            ->where('ingredients.finished_product_id', $data['product_id'])
            ->where('ingredients.size', $data['size'] ?? '')
            ->select('ingredients.raw_material_id', 'ingredients.quantity_consumed', 'products.name', 'products.consume_unit')
            ->get();

        return response()->json(['ingredients' => $rows]);
    }

    /** @return array<int, float> */
    public static function pendingUnitsByConfigId(): array
    {
        $totals = [];

        foreach (DB::table('fridge_pending_label_items')
            ->join('fridge_pending_labels', 'fridge_pending_labels.id', '=', 'fridge_pending_label_items.fridge_pending_label_id')
            ->where('fridge_pending_labels.status', FridgePendingLabel::STATUS_PENDING)
            ->selectRaw('fridge_pending_label_items.fridge_product_config_id as cid, SUM(fridge_pending_label_items.unit_count) as total')
            ->groupBy('fridge_pending_label_items.fridge_product_config_id')
            ->get() as $row) {
            $totals[(int) $row->cid] = (float) $row->total;
        }

        foreach (FridgePendingLabel::query()
            ->where('status', FridgePendingLabel::STATUS_PENDING)
            ->whereNotNull('fridge_product_config_id')
            ->whereDoesntHave('items')
            ->get() as $label) {
            $id = (int) $label->fridge_product_config_id;
            $totals[$id] = ($totals[$id] ?? 0) + (float) $label->unit_count;
        }

        return $totals;
    }

    public function storeCombinedLabel(Request $request): JsonResponse
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }

        $data = $request->validate([
            'items' => 'required|array|min:2',
            'items.*.fridge_product_config_id' => 'required|exists:fridge_product_configs,id',
            'items.*.unit_count' => 'required|numeric|min:0.001',
            'items.*.ingredient_mode' => 'nullable|in:none,all,custom',
        ]);

        $configs = FridgeProductConfig::query()
            ->with('ingredientRules')
            ->where('is_active', true)
            ->whereIn('id', collect($data['items'])->pluck('fridge_product_config_id'))
            ->get()
            ->keyBy('id');

        if ($configs->count() !== count($data['items'])) {
            return response()->json(['message' => 'أحد المنتجات غير مفعّل أو غير موجود للتلاجة.'], 422);
        }

        $label = DB::transaction(function () use ($data, $configs) {
            $label = FridgePendingLabel::create([
                'label_code' => $this->generateFridgeLabelCode(),
                'status' => FridgePendingLabel::STATUS_PENDING,
            ]);

            foreach ($data['items'] as $row) {
                $config = $configs->get((int) $row['fridge_product_config_id']);
                if (! $config) {
                    continue;
                }
                FridgePendingLabelItem::create([
                    'fridge_pending_label_id' => $label->id,
                    'fridge_product_config_id' => $config->id,
                    'product_id' => $config->product_id,
                    'size' => $config->size ?? '',
                    'unit_count' => (float) $row['unit_count'],
                    'ingredient_mode' => $this->fridgeService->modeForConfig($config, $row['ingredient_mode'] ?? null),
                ]);
            }

            return $label;
        });

        $label->load(['items.product']);

        return response()->json([
            'id' => $label->id,
            'label_code' => $label->label_code,
            'items' => $label->items->map(function (FridgePendingLabelItem $item) use ($configs) {
                $config = $configs->get((int) $item->fridge_product_config_id);

                return [
                    'fridge_product_config_id' => $item->fridge_product_config_id,
                    'product_name' => $item->product?->name,
                    'size' => $item->size,
                    'unit_count' => (float) $item->unit_count,
                    'coding_ingredients' => $config
                        ? $this->fridgeService->codingIngredientsForDisplay($config, (float) $item->unit_count, $item->ingredient_mode)
                        : [],
                ];
            })->values()->all(),
        ]);
    }

    public function storeLabel(Request $request, FridgeProductConfig $config): JsonResponse|RedirectResponse
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }

        if (! $config->is_active) {
            if ($request->expectsJson() || $request->isXmlHttpRequest()) {
                return response()->json(['message' => 'لا يمكن تكويد منتج مؤرشف.'], 422);
            }

            return back()->withErrors(['fridge' => 'لا يمكن تكويد منتج مؤرشف.']);
        }

        $data = $request->validate([
            'unit_count' => 'required|numeric|min:0.001',
            'ingredient_mode' => 'nullable|in:none,all,custom',
        ]);

        $units = (float) $data['unit_count'];
        $ingredientMode = $this->fridgeService->modeForConfig($config, $data['ingredient_mode'] ?? null);

        $label = FridgePendingLabel::create([
            'fridge_product_config_id' => $config->id,
            'product_id' => $config->product_id,
            'size' => $config->size ?? '',
            'label_code' => $this->generateFridgeLabelCode(),
            'unit_count' => $units,
            'ingredient_mode' => $ingredientMode,
            'status' => FridgePendingLabel::STATUS_PENDING,
        ]);

        FridgePendingLabelItem::create([
            'fridge_pending_label_id' => $label->id,
            'fridge_product_config_id' => $config->id,
            'product_id' => $config->product_id,
            'size' => $config->size ?? '',
            'unit_count' => $units,
            'ingredient_mode' => $ingredientMode,
        ]);

        $label->loadMissing('product');

        if ($request->expectsJson() || $request->isXmlHttpRequest()) {
            return response()->json([
                'id' => $label->id,
                'label_code' => $label->label_code,
                'unit_count' => (float) $label->unit_count,
                'product_name' => $label->product?->name,
                'size' => $label->size,
                'coding_ingredients' => $this->fridgeService->codingIngredientsForDisplay(
                    $config,
                    (float) $label->unit_count,
                    $label->ingredient_mode
                ),
            ]);
        }

        return redirect()->route('admin.fridge.labels.print', $label);
    }

    public function printLabel(FridgePendingLabel $label)
    {
        $this->requireHubRoles();
        if (! $this->isCentralHub()) {
            abort(403);
        }

        $lines = $label->resolveLines();
        $lines->each(function (FridgePendingLabelItem $item) {
            $item->loadMissing(['config.ingredientRules']);
        });

        $linePayload = $lines->map(function (FridgePendingLabelItem $item) {
            $config = $item->config;
            $mode = $item->ingredient_mode ?: $config?->deduct_on_sale;

            return [
                'product_name' => $item->product?->name ?? '—',
                'size' => $item->size,
                'unit_count' => (float) $item->unit_count,
                'coding_ingredients' => $config
                    ? $this->fridgeService->codingIngredientsForDisplay($config, (float) $item->unit_count, $mode)
                    : [],
            ];
        })->values();

        return Inertia::render('Admin/RawMaterials/PrintFridgeLabel', [
            'label' => [
                'label_code' => $label->label_code,
                'status' => $label->status,
                'unit_count' => $lines->count() === 1 ? (float) $lines->first()->unit_count : null,
                'size' => $lines->count() === 1 ? $lines->first()->size : null,
                'coding_ingredients' => $lines->count() === 1 ? ($linePayload->first()['coding_ingredients'] ?? []) : [],
            ],
            'productName' => $lines->count() === 1
                ? ($lines->first()->product?->name ?? '')
                : 'كود مجمّع — '.$lines->count().' منتجات',
            'lines' => $linePayload->all(),
        ]);
    }

    public function fridgePullForm(Request $request)
    {
        $user = auth()->user();
        if (! $user || ! $user->canAny(['inventory.fridge_pull', 'inventory.fridge_manage', 'inventory.manage'])) {
            abort(403);
        }

        if ($this->isCentralHub()) {
            return redirect()->route('dashboard')
                ->with('error', 'اختر فرعاً من لوحة التحكم لسحب منتجات التلاجة.');
        }

        $branchId = BranchContext::requireId();
        $maxBusinessDay = Employee::businessDayAnchorFromNow();
        $selectedDate = $request->input('date', $maxBusinessDay);

        try {
            $selectedDate = Carbon::parse($selectedDate)->toDateString();
        } catch (\Throwable) {
            $selectedDate = $maxBusinessDay;
        }

        if ($selectedDate > $maxBusinessDay) {
            $selectedDate = $maxBusinessDay;
        }

        [$dayStart, $dayEnd] = Employee::businessDayBoundsForAnchor($selectedDate);

        $tenant = Tenant::query()->find($user->tenant_id);
        $barcodeSaleEnabled = (bool) ($tenant?->fridge_barcode_sale_enabled);

        $todayPulls = FridgePendingLabel::query()
            ->with(['product:id,name', 'items.product:id,name', 'receivedBy:id,name', 'unitBarcodes:id,fridge_pending_label_id,printed_at'])
            ->where('branch_id', $branchId)
            ->where('status', FridgePendingLabel::STATUS_RECEIVED)
            ->whereBetween('received_at', [$dayStart, $dayEnd])
            ->orderByDesc('received_at')
            ->get()
            ->map(function (FridgePendingLabel $l) use ($barcodeSaleEnabled) {
                $lines = $l->resolveLines();
                $combined = $lines->count() > 1;
                $printStatus = $barcodeSaleEnabled
                    ? $this->unitBarcodeService->printStatusForLabel($l)
                    : ['total' => 0, 'printed' => 0, 'unprinted' => 0, 'status' => 'none'];

                return [
                    'id' => $l->id,
                    'received_at' => $l->received_at?->format('H:i'),
                    'received_by_name' => $l->receivedBy?->name,
                    'product_name' => $combined
                        ? 'كود مجمّع ('.$lines->count().' منتجات)'
                        : ($lines->first()?->product?->name ?? '—'),
                    'unit_count' => $combined ? null : (float) ($lines->first()?->unit_count ?? 0),
                    'size' => $combined ? null : $lines->first()?->size,
                    'label_code' => $l->label_code,
                    'lines' => $combined ? $lines->map(fn ($item) => [
                        'product_name' => $item->product?->name,
                        'unit_count' => (float) $item->unit_count,
                        'size' => $item->size,
                    ])->values()->all() : [],
                    'unit_print' => $printStatus,
                ];
            });

        return Inertia::render('Admin/RawMaterials/FridgePull', [
            'todayPulls' => $todayPulls,
            'selectedDate' => $selectedDate,
            'maxBusinessDay' => $maxBusinessDay,
            'businessDayLabel' => Employee::periodTextForAnchorDate($selectedDate),
            'branchName' => Branch::find($branchId)?->name ?? '',
            'fridgeBarcodeSaleEnabled' => $barcodeSaleEnabled,
        ]);
    }

    public function printUnitLabels(Request $request, FridgePendingLabel $label)
    {
        $user = auth()->user();
        if (! $user || ! $user->canAny(['inventory.fridge_pull', 'inventory.fridge_manage', 'inventory.manage'])) {
            abort(403);
        }

        abort_unless((int) $label->tenant_id === (int) $user->tenant_id, 403);
        abort_unless($label->status === FridgePendingLabel::STATUS_RECEIVED, 404);

        if (BranchContext::hasBranch()) {
            abort_unless((int) $label->branch_id === (int) BranchContext::requireId(), 403);
        }

        $units = FridgeUnitBarcode::query()
            ->with('product:id,name')
            ->where('fridge_pending_label_id', $label->id)
            ->orderBy('id')
            ->get();

        if ($units->isEmpty()) {
            return redirect()->route('admin.fridge.pull')
                ->with('error', 'لا توجد أكواد وحدات لهذا السحب (قد يكون المنتج مستثنى من الباركود).');
        }

        return Inertia::render('Admin/RawMaterials/PrintFridgeUnitLabels', [
            'labelId' => $label->id,
            'labelCode' => $label->label_code,
            'units' => $units->map(fn (FridgeUnitBarcode $u) => [
                'id' => $u->id,
                'unit_code' => $u->unit_code,
                'short_code' => $u->short_code,
                'product_name' => $u->product?->name ?? '—',
                'size' => $u->size,
                'coded_at' => $u->coded_at?->format('Y-m-d') ?? $u->created_at?->format('Y-m-d'),
                'printed_at' => $u->printed_at?->format('Y-m-d H:i'),
            ])->values()->all(),
        ]);
    }

    public function markUnitLabelsPrinted(Request $request, FridgePendingLabel $label): RedirectResponse|JsonResponse
    {
        $user = auth()->user();
        if (! $user || ! $user->canAny(['inventory.fridge_pull', 'inventory.fridge_manage', 'inventory.manage'])) {
            abort(403);
        }

        abort_unless((int) $label->tenant_id === (int) $user->tenant_id, 403);

        $ids = FridgeUnitBarcode::query()
            ->where('fridge_pending_label_id', $label->id)
            ->pluck('id');

        $this->unitBarcodeService->markPrinted($ids);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'تم تسجيل طباعة أكواد الوحدات.');
    }

    public function fridgePullStore(Request $request, PendingLabelReceiveService $receive): RedirectResponse
    {
        $user = auth()->user();
        if (! $user || ! $user->canAny(['inventory.fridge_pull', 'inventory.fridge_manage', 'inventory.manage'])) {
            abort(403);
        }

        $branchId = BranchContext::requireId();
        $data = $request->validate(['label_code' => 'required|string|max:64']);
        $code = strtoupper(trim($data['label_code']));

        $label = FridgePendingLabel::query()
            ->where('label_code', $code)
            ->where('status', FridgePendingLabel::STATUS_PENDING)
            ->first();

        if (! $label) {
            return back()->withErrors(['label_code' => 'كود التلاجة غير صالح أو تم سحبه مسبقاً.'])->withInput();
        }

        try {
            $result = $receive->receiveFridge($label, $branchId, $user);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        $message = $result['line_count'] > 1
            ? "تم سحب {$result['line_count']} منتجات إلى التلاجة."
            : 'تم سحب المنتج إلى تلاجة الفرع.';

        return redirect()->route('admin.fridge.pull')->with('success', $message);
    }

    /**
     * تحويل كود ثلاجة معلّق مباشرة لتلاجة فرع من المركز.
     */
    public function assignLabelToBranch(Request $request, PendingLabelReceiveService $receive): JsonResponse
    {
        abort_unless($request->user()?->can('inventory.direct_branch_transfer'), 403);
        abort_unless($this->isCentralHub(), 403);

        $data = $request->validate([
            'label_id' => 'nullable|integer|exists:fridge_pending_labels,id',
            'label_code' => 'nullable|string|max:64',
            'branch_id' => 'required|integer|exists:branches,id',
        ]);

        if (empty($data['label_id']) && empty($data['label_code'])) {
            return response()->json(['message' => 'يجب تحديد الكود.'], 422);
        }

        $branch = Branch::withoutGlobalScopes()
            ->where('tenant_id', $request->user()->tenant_id)
            ->where('is_active', true)
            ->findOrFail($data['branch_id']);

        $labelQuery = FridgePendingLabel::query()
            ->where('status', FridgePendingLabel::STATUS_PENDING);

        if (! empty($data['label_id'])) {
            $labelQuery->where('id', $data['label_id']);
        } else {
            $labelQuery->where('label_code', strtoupper(trim($data['label_code'])));
        }

        $label = $labelQuery->first();
        if (! $label) {
            return response()->json(['message' => 'كود التلاجة غير صالح أو تم سحبه مسبقاً.'], 422);
        }

        try {
            $receive->receiveFridge($label, (int) $branch->id, $request->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'تعذر تحويل الكود.';

            return response()->json(['message' => $msg], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'تم تحويل الكود إلى تلاجة فرع '.$branch->name.'.',
            'branch_id' => $branch->id,
            'branch_name' => $branch->name,
            'label_code' => $label->label_code,
            'received_by' => $request->user()->name,
        ]);
    }
}
