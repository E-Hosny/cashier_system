<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Tenant;
use App\Services\FridgeWasteService;
use App\Support\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FridgeWasteController extends Controller
{
    public function __construct(
        private FridgeWasteService $wasteService
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user?->can('inventory.fridge_waste'), 403);

        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        abort_unless(
            $tenant->fridge_barcode_sale_enabled && $tenant->fridge_waste_enabled,
            404
        );

        $branchId = BranchContext::requireId();
        $branch = Branch::query()
            ->where('tenant_id', $tenant->id)
            ->findOrFail($branchId);

        $payload = $this->wasteService->buildForBranch((int) $tenant->id, $branchId);

        return Inertia::render('Admin/FridgeWaste/Index', [
            'branch' => [
                'id' => $branch->id,
                'name' => $branch->name,
            ],
            'stockTotal' => $payload['stock_total'],
            'groups' => $payload['groups'],
            'recentWaste' => $payload['recent_waste'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->can('inventory.fridge_waste'), 403);

        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        abort_unless(
            $tenant->fridge_barcode_sale_enabled && $tenant->fridge_waste_enabled,
            404
        );

        $branchId = BranchContext::requireId();

        $data = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'size' => 'nullable|string|max:50',
            'coded_at' => 'required|date_format:Y-m-d',
            'quantity' => 'required|integer|min:1|max:500',
            'note' => 'nullable|string|max:255',
        ]);

        try {
            $result = $this->wasteService->wasteGroup(
                (int) $tenant->id,
                $branchId,
                (int) $data['product_id'],
                (string) ($data['size'] ?? ''),
                $data['coded_at'],
                (int) $data['quantity'],
                $user,
                $data['note'] ?? null
            );
        } catch (\Throwable $e) {
            return redirect()
                ->route('admin.fridge-waste.index')
                ->with('error', $e->getMessage());
        }

        $sizeLabel = ($data['size'] ?? '') !== '' ? ' ('.$data['size'].')' : '';

        return redirect()
            ->route('admin.fridge-waste.index')
            ->with(
                'success',
                'تم تسجيل هالك '.$result['wasted_count'].' وحدة من «'.$result['product_name'].$sizeLabel
                .'» بتاريخ '.$result['coded_at'].' وخصمها من مخزون التلاجة.'
            );
    }
}
