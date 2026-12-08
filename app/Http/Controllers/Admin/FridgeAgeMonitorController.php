<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\FridgeAgeMonitorService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FridgeAgeMonitorController extends Controller
{
    public function __construct(
        private FridgeAgeMonitorService $monitor
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user?->can('inventory.fridge_monitor'), 403);

        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        abort_unless($tenant->fridge_barcode_sale_enabled, 404);

        $payload = $this->monitor->build((int) $tenant->id);

        return Inertia::render('Admin/FridgeMonitor/Index', [
            'monitor' => $payload,
            'tenantName' => $tenant->name,
            'fridgeWasteEnabled' => (bool) $tenant->fridge_waste_enabled,
        ]);
    }
}
