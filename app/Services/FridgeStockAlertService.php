<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchFridgeStock;
use App\Models\FridgeProductConfig;
use App\Models\FridgeStockAlertRecipient;
use App\Models\FridgeStockAlertState;
use App\Models\FridgeUnitBarcode;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\FridgeStockAlertNotification;
use App\Support\WebPushSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use NotificationChannels\WebPush\PushSubscription;

class FridgeStockAlertService
{
    public function __construct(
        private FridgeUnitBarcodeService $unitBarcodeService,
        private FridgeWasteService $wasteService,
    ) {}

    public function scheduleProductCheck(?int $tenantId, int $branchId, int $productId, string $size): void
    {
        if (! $tenantId || $branchId <= 0 || $productId <= 0) {
            return;
        }

        $size = $size ?? '';

        DB::afterCommit(function () use ($tenantId, $branchId, $productId, $size) {
            $this->checkProduct($tenantId, $branchId, $productId, $size);
        });
    }

    public function checkProduct(int $tenantId, int $branchId, int $productId, string $size): void
    {
        $config = FridgeProductConfig::query()
            ->where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('size', $size ?? '')
            ->where('is_active', true)
            ->first();

        if (! $config) {
            return;
        }

        $this->checkConfigBranch($config, $branchId);
    }

    public function checkConfig(FridgeProductConfig $config): void
    {
        $branchIds = Branch::query()
            ->where('tenant_id', $config->tenant_id)
            ->pluck('id');

        foreach ($branchIds as $branchId) {
            $this->checkConfigBranch($config, (int) $branchId);
        }
    }

    public function checkTenant(int $tenantId): void
    {
        $configs = FridgeProductConfig::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereNotNull('stock_alert_qty')
            ->get();

        foreach ($configs as $config) {
            $this->checkConfig($config);
        }
    }

    public function checkAllTenants(): int
    {
        $tenantIds = FridgeProductConfig::query()
            ->where('is_active', true)
            ->whereNotNull('stock_alert_qty')
            ->distinct()
            ->pluck('tenant_id');

        foreach ($tenantIds as $tenantId) {
            $this->checkTenant((int) $tenantId);
        }

        return $tenantIds->count();
    }

    public function displayedQuantity(FridgeProductConfig $config, int $branchId): float
    {
        $tenant = Tenant::query()->find($config->tenant_id);

        if ($this->unitBarcodeService->configRequiresUnitBarcode($config, $tenant)) {
            $query = FridgeUnitBarcode::query()
                ->where('tenant_id', $config->tenant_id)
                ->where('branch_id', $branchId)
                ->where('fridge_product_config_id', $config->id)
                ->where('status', FridgeUnitBarcode::STATUS_IN_STOCK);

            if ($this->wasteService->usesNetNonExpiredStock($tenant)) {
                $this->wasteService->constrainQueryToNonExpiredStock($query);
            }

            return (float) $query->count();
        }

        return (float) (BranchFridgeStock::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $config->product_id)
            ->where('size', $config->size ?? '')
            ->value('quantity') ?? 0);
    }

    /**
     * @return list<int>
     */
    public function recipientIds(int $tenantId): array
    {
        return FridgeStockAlertRecipient::query()
            ->where('tenant_id', $tenantId)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function checkConfigBranch(FridgeProductConfig $config, int $branchId): void
    {
        $threshold = $config->stock_alert_qty;
        if ($threshold === null || ! $config->is_active) {
            FridgeStockAlertState::query()
                ->where('branch_id', $branchId)
                ->where('fridge_product_config_id', $config->id)
                ->delete();

            return;
        }

        $qty = $this->displayedQuantity($config, $branchId);
        $state = FridgeStockAlertState::query()->firstOrCreate(
            [
                'branch_id' => $branchId,
                'fridge_product_config_id' => $config->id,
            ],
            [
                'tenant_id' => $config->tenant_id,
                'alerted' => false,
            ]
        );

        if ($qty > (float) $threshold) {
            if ($state->alerted) {
                $state->update(['alerted' => false]);
            }

            return;
        }

        if ($state->alerted) {
            return;
        }

        $recipientIds = $this->recipientIds((int) $config->tenant_id);
        if ($recipientIds === []) {
            return;
        }

        $this->notify($config, $branchId, $qty, (float) $threshold, $recipientIds);
        $state->update(['alerted' => true]);
    }

    /**
     * @param  list<int>  $recipientIds
     */
    private function notify(FridgeProductConfig $config, int $branchId, float $qty, float $threshold, array $recipientIds): void
    {
        $config->loadMissing('product:id,name');
        $branchName = Branch::query()->whereKey($branchId)->value('name') ?: ('فرع #'.$branchId);
        $productName = $config->product?->name ?: 'منتج التلاجة';
        $size = trim((string) ($config->size ?? ''));
        $sizeNames = [
            'small' => 'صغير',
            'medium' => 'وسط',
            'large' => 'كبير',
            'extra_large' => 'كان كبير',
        ];
        $sizeLabel = $size !== '' ? ' ('.($sizeNames[$size] ?? $size).')' : '';
        $qtyLabel = $this->formatQty($qty);
        $thresholdLabel = $this->formatQty($threshold);

        $title = 'تنبيه كمية التلاجة';
        $body = "{$branchName}: {$productName}{$sizeLabel} المتبقي {$qtyLabel} ووصل لحد التنبيه {$thresholdLabel}.";
        $url = url('/raw-materials?tab=fridge&view_scope=central');

        $tenant = Tenant::query()->find($config->tenant_id);
        $pushEnabled = (bool) ($tenant?->web_push_enabled);

        $users = User::query()
            ->where('tenant_id', $config->tenant_id)
            ->whereIn('id', $recipientIds)
            ->get();

        foreach ($users as $user) {
            try {
                $user->notify(new FridgeStockAlertNotification(
                    title: $title,
                    body: $body,
                    url: $url,
                    delivery: FridgeStockAlertNotification::DELIVERY_DATABASE,
                ));

                if (! $pushEnabled) {
                    continue;
                }

                $subscriptions = PushSubscription::query()
                    ->where('subscribable_type', $user->getMorphClass())
                    ->where('subscribable_id', $user->id)
                    ->get();

                $push = new FridgeStockAlertNotification(
                    title: $title,
                    body: $body,
                    url: $url,
                    delivery: FridgeStockAlertNotification::DELIVERY_PUSH,
                );

                foreach ($subscriptions as $subscription) {
                    $report = WebPushSender::sendToSubscription(
                        $subscription,
                        $push->toWebPush($user, $push),
                    );

                    Log::info('fridge.stock_alert.push', [
                        'user_id' => $user->id,
                        'subscription_id' => $subscription->id,
                        'success' => $report['success'] ?? false,
                        'status' => $report['status'] ?? null,
                        'reason' => $report['reason'] ?? null,
                    ]);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function formatQty(float $qty): string
    {
        return abs($qty - round($qty)) < 0.0001
            ? (string) (int) round($qty)
            : rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
    }
}
