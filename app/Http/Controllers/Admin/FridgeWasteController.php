<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Tenant;
use App\Services\FridgeWasteService;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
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

    public function store(Request $request): RedirectResponse|JsonResponse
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
            'unit_code' => 'required|string|max:64',
            'note' => 'nullable|string|max:255',
        ]);

        try {
            $result = $this->wasteService->wasteByUnitCode(
                (int) $tenant->id,
                $branchId,
                $data['unit_code'],
                $user,
                $data['note'] ?? null
            );
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()
                ->route('admin.fridge-waste.index')
                ->with('error', $e->getMessage());
        }

        $sizeLabel = $result['size'] !== '' ? ' ('.$result['size'].')' : '';
        $codeLabel = $result['short_code']
            ? $result['short_code'].' / '.$result['unit_code']
            : $result['unit_code'];
        $message = 'تم تسجيل هالك الوحدة «'.$codeLabel.'» — '
            .$result['product_name'].$sizeLabel
            .($result['coded_at'] ? ' · تكويد '.$result['coded_at'] : '')
            .' وخصمها من مخزون التلاجة.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'short_code' => $result['short_code'] ?? null,
                'unit' => $result,
            ]);
        }

        return redirect()
            ->route('admin.fridge-waste.index')
            ->with('success', $message);
    }
}
