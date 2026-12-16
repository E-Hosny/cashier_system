<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeePosition;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class EmployeePositionController extends Controller
{
    public function index()
    {
        $positions = EmployeePosition::query()
            ->orderBy('name')
            ->get()
            ->map(function (EmployeePosition $position) {
                return [
                    'id' => $position->id,
                    'name' => $position->name,
                    'employees_count' => Employee::query()
                        ->withoutGlobalScope('branch')
                        ->where('position', $position->name)
                        ->count(),
                ];
            });

        return Inertia::render('Admin/Employees/Positions/Index', [
            'positions' => $positions,
        ]);
    }

    public function store(Request $request)
    {
        $tenantId = (int) auth()->user()->tenant_id;

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('employee_positions', 'name')->where(fn ($q) => $q->where('tenant_id', $tenantId)),
            ],
        ]);

        $validated['name'] = trim($validated['name']);

        EmployeePosition::create($validated);

        return redirect()->route('admin.employees.positions.index')
            ->with('success', 'تم إضافة الوظيفة بنجاح');
    }

    public function update(Request $request, EmployeePosition $position)
    {
        $tenantId = (int) auth()->user()->tenant_id;

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('employee_positions', 'name')
                    ->where(fn ($q) => $q->where('tenant_id', $tenantId))
                    ->ignore($position->id),
            ],
        ]);

        $newName = trim($validated['name']);
        $oldName = $position->name;

        $position->update(['name' => $newName]);

        if ($oldName !== $newName) {
            Employee::query()
                ->withoutGlobalScope('branch')
                ->where('position', $oldName)
                ->update(['position' => $newName]);
        }

        return redirect()->route('admin.employees.positions.index')
            ->with('success', 'تم تحديث الوظيفة بنجاح');
    }

    public function destroy(EmployeePosition $position)
    {
        Employee::query()
            ->withoutGlobalScope('branch')
            ->where('position', $position->name)
            ->update(['position' => null]);

        $position->delete();

        return redirect()->route('admin.employees.positions.index')
            ->with('success', 'تم حذف الوظيفة بنجاح');
    }
}
