<?php

namespace App\Console\Commands;

use App\Services\FridgeStockAlertService;
use Illuminate\Console\Command;

class CheckFridgeStockAlerts extends Command
{
    protected $signature = 'fridge:check-stock-alerts';

    protected $description = 'Notify selected users when a branch fridge product reaches its alert quantity';

    public function handle(FridgeStockAlertService $alerts): int
    {
        $tenants = $alerts->checkAllTenants();
        $this->info("Checked fridge stock alerts for {$tenants} tenant(s).");

        return self::SUCCESS;
    }
}
