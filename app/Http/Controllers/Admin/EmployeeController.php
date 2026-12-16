<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\SalaryDelivery;
use App\Models\EmployeeDiscount;
use App\Models\EmployeeSalaryWithdrawal;
use App\Models\AttendanceGroup;
use App\Models\EmployeePosition;
use App\Models\Branch;
use App\Services\AttendanceLateDeductionService;
use App\Services\EmployeeSalaryWithdrawalService;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Carbon\Carbon;

class EmployeeController extends Controller
{
    public function __construct(
        private AttendanceLateDeductionService $lateDeductionService,
        private EmployeeSalaryWithdrawalService $withdrawalService
    ) {}
    /**
     * عرض صفحة إدارة الموظفين
     */
    public function index(Request $request)
    {
        $maxAnchor = Employee::businessDayAnchorFromNow();
        $selectedAnchor = $maxAnchor;
        $user = auth()->user();
        $canFilterBranches = $user?->canViewEmployeesAcrossBranches() ?? false;

        $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'branch_id' => 'nullable|integer',
            'view' => 'nullable|in:all',
        ]);

        if ($request->filled('date')) {
            $candidate = Carbon::parse($request->query('date'))->toDateString();
            if ($candidate <= $maxAnchor) {
                $selectedAnchor = $candidate;
            }
        }

        $isViewingTodayBusinessDay = $selectedAnchor === $maxAnchor;

        $wantsAllBranches = $canFilterBranches && (
            ($user?->isHrOnly() ?? false)
            || $request->query('view') === 'all'
            || BranchContext::id() === null
        );

        $branchOptions = $canFilterBranches
            ? Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        $selectedBranchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;
        if ($selectedBranchId && $branchOptions->every(fn ($branch) => (int) $branch->id !== $selectedBranchId)) {
            $selectedBranchId = null;
        }

        $employeesQuery = Employee::query()
            ->where('is_active', true)
            ->with([
                'attendanceDependencyEmployee:id,name',
                'attendanceGroup:id,name,max_present',
                'workSchedules',
                'branch:id,name',
            ])
            ->select([
                'id',
                'name',
                'phone',
                'position',
                'salary_type',
                'hourly_rate',
                'fixed_salary',
                'daily_salary',
                'is_active',
                'branch_id',
                'attendance_dependency_employee_id',
                'attendance_group_id',
                'expected_checkin_time',
                'expected_checkout_time',
            ]);

        if ($wantsAllBranches) {
            $employeesQuery->withoutGlobalScope('branch');
            if ($selectedBranchId) {
                $employeesQuery->where('employees.branch_id', $selectedBranchId);
            }
        }

        $employees = $employeesQuery->get();
        $employeeIds = $employees->pluck('id');

        [$dayStart, $dayEnd] = Employee::businessDayBoundsForAnchor($selectedAnchor);

        // استعلامات مجمّعة بدل N+1 لكل موظف
        $openAttendances = EmployeeAttendance::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereNull('checkout_time')
            ->orderByDesc('checkin_time')
            ->get(['id', 'employee_id', 'checkin_time', 'checkout_time', 'late_minutes'])
            ->unique('employee_id')
            ->keyBy('employee_id');

        $dayAttendances = EmployeeAttendance::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('checkin_time', [$dayStart, $dayEnd])
            ->orderByDesc('checkin_time')
            ->get(['id', 'employee_id', 'checkin_time', 'checkout_time', 'late_minutes'])
            ->groupBy('employee_id');

        $dayDiscounts = EmployeeDiscount::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('discount_date', $selectedAnchor)
            ->orderByDesc('created_at')
            ->get(['id', 'employee_id', 'amount', 'reason', 'source', 'discount_date', 'created_at'])
            ->groupBy('employee_id');

        $pendingDiscounts = EmployeeDiscount::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereNull('discount_date')
            ->where(function ($q) {
                $q->whereNull('source')
                    ->orWhere('source', EmployeeDiscount::SOURCE_MANUAL)
                    ->orWhere('source', EmployeeDiscount::SOURCE_FRIDGE_SHORTAGE);
            })
            ->orderBy('created_at')
            ->get(['id', 'employee_id', 'amount', 'reason', 'source'])
            ->groupBy('employee_id');

        $dayDeliveries = SalaryDelivery::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('salary_date', $selectedAnchor)
            ->get()
            ->keyBy('employee_id');

        $handedOutToday = SalaryDelivery::query()
            ->deliveredDuringBusinessDay($selectedAnchor)
            ->whereIn('employee_id', $employeeIds)
            ->orderBy('salary_date')
            ->orderBy('id')
            ->get()
            ->groupBy('employee_id');

        $canViewSalaryAmounts = $this->viewerCanSeeSalaryAmountsOnIndex();
        $now = Carbon::now();

        $rows = $employees->map(function (Employee $employee) use (
            $selectedAnchor,
            $isViewingTodayBusinessDay,
            $openAttendances,
            $dayAttendances,
            $dayDiscounts,
            $pendingDiscounts,
            $dayDeliveries,
            $handedOutToday,
            $canViewSalaryAmounts,
            $dayEnd,
            $now
        ) {
            $isFixed = $employee->isFixedSalary();
            $currentAttendance = $openAttendances->get($employee->id);
            $records = collect($dayAttendances->get($employee->id, []));
            $discounts = collect($dayDiscounts->get($employee->id, []));
            $pending = $isFixed ? collect() : collect($pendingDiscounts->get($employee->id, []));
            $delivery = $dayDeliveries->get($employee->id);
            $handedItems = collect($handedOutToday->get($employee->id, []));

            $todayHours = 0.0;
            foreach ($records as $attendance) {
                $checkinTime = Carbon::parse($attendance->checkin_time);
                $checkoutTime = $attendance->checkout_time
                    ? Carbon::parse($attendance->checkout_time)
                    : $now->copy();

                if ($checkoutTime->gt($dayEnd)) {
                    $checkoutTime = $dayEnd->copy();
                }

                $todayHours += $checkinTime->diffInHours($checkoutTime, true);
            }
            $todayHours = round($todayHours, 2);

            $discountTotal = round((float) $discounts->sum('amount'), 2);
            $todayAmount = 0.0;
            if ($employee->isDailySalary()) {
                $todayAmount = $records->isNotEmpty()
                    ? round(max(0, (float) $employee->daily_salary - $discountTotal), 2)
                    : 0.0;
            } elseif (! $isFixed) {
                $todayAmount = $employee->capHourlyPayout(max(0, ($todayHours * (float) $employee->hourly_rate) - $discountTotal));
            }

            $pendingMapped = $pending->map(fn (EmployeeDiscount $d) => [
                'id' => $d->id,
                'amount' => (float) $d->amount,
                'reason' => $d->reason,
                'source' => $d->source,
            ])->values()->all();

            $isDelivered = $delivery && $delivery->isDelivered();

            return [
                'id' => $employee->id,
                'name' => $employee->name,
                'phone' => $employee->phone,
                'position' => $employee->position,
                'salary_type' => $employee->salary_type ?? Employee::SALARY_TYPE_HOURLY,
                'hourly_rate' => $canViewSalaryAmounts && ! $isFixed && ! $employee->isDailySalary() ? (float) $employee->hourly_rate : null,
                'fixed_salary' => $canViewSalaryAmounts && $isFixed ? (float) $employee->fixed_salary : null,
                'daily_salary' => $canViewSalaryAmounts && $employee->isDailySalary() ? (float) $employee->daily_salary : null,
                'branch_id' => $employee->branch_id,
                'branch_name' => optional($employee->branch)->name,
                'attendance_dependency_employee_name' => optional($employee->attendanceDependencyEmployee)->name,
                'attendance_group_name' => optional($employee->attendanceGroup)->name,
                'attendance_group_max_present' => optional($employee->attendanceGroup)->max_present,
                'expected_checkin_display' => $employee->scheduleSummaryForDisplay(),
                'expected_checkout_display' => $employee->formattedExpectedCheckoutTime(),
                'current_attendance' => $currentAttendance ? [
                    'id' => $currentAttendance->id,
                    'checkin_time' => optional($currentAttendance->checkin_time)?->toDateTimeString(),
                    'checkout_time' => optional($currentAttendance->checkout_time)?->toDateTimeString(),
                    'late_minutes' => (int) ($currentAttendance->late_minutes ?? 0),
                ] : null,
                'is_present' => $isViewingTodayBusinessDay && $currentAttendance !== null,
                'today_hours' => $todayHours,
                'today_amount' => $todayAmount,
                'today_attendance_records' => $records->map(fn ($record) => [
                    'id' => $record->id,
                    'checkin_time' => optional($record->checkin_time)?->toDateTimeString(),
                    'checkout_time' => optional($record->checkout_time)?->toDateTimeString(),
                    'late_minutes' => (int) ($record->late_minutes ?? 0),
                ])->values()->all(),
                'today_discounts' => $discounts->map(fn ($d) => [
                    'id' => $d->id,
                    'amount' => (float) $d->amount,
                    'reason' => $d->reason,
                    'source' => $d->source,
                ])->values()->all(),
                'today_discount_total' => $discountTotal,
                'pending_discounts' => $pendingMapped,
                'pending_discount_total' => round((float) $pending->sum('amount'), 2),
                'today_delivery_status' => $delivery ? [
                    'id' => $delivery->id,
                    'status' => $delivery->status,
                    'total_amount' => (float) $delivery->total_amount,
                    'delivered_at' => optional($delivery->delivered_at)?->toDateTimeString(),
                    'status_text' => $delivery->status_text,
                ] : null,
                'is_salary_delivered' => $isDelivered,
                'delivery_status_text' => $delivery ? $delivery->status_text : 'غير محدد',
                // بدون حساب دفتر الدين الكامل هنا — التحقق النهائي عند السحب
                'fixed_salary_month' => $isFixed ? ['can_withdraw' => true] : null,
                'handed_out_today_amount' => round((float) $handedItems->sum('total_amount'), 2),
                'handed_out_today_deliveries' => $handedItems->map(function (SalaryDelivery $delivery) use ($selectedAnchor) {
                    $salaryDate = $delivery->salary_date?->toDateString();

                    return [
                        'id' => $delivery->id,
                        'salary_date' => $salaryDate,
                        'salary_date_arabic' => $delivery->salary_date?->format('d/m/Y'),
                        'is_selected_day' => $salaryDate === $selectedAnchor,
                        'hours_worked' => round((float) $delivery->hours_worked, 2),
                        'total_amount' => round((float) $delivery->total_amount, 2),
                        'delivered_at' => optional($delivery->delivered_at)?->format('Y-m-d H:i:s'),
                    ];
                })->values()->all(),
            ];
        });

        if ($wantsAllBranches) {
            $rows = $rows
                ->sortBy(fn ($row) => [$row['branch_name'] ?? '', $row['name'] ?? ''])
                ->values();
        } else {
            $rows = $rows->values();
        }

        $currentPeriodText = Employee::periodTextForAnchorDate($selectedAnchor);

        return Inertia::render('Admin/Employees/Index', [
            'employees' => $rows,
            'totalTodayAmount' => round((float) $rows->sum('today_amount'), 2),
            'totalTodayHours' => round((float) $rows->sum('today_hours'), 2),
            'totalDeliveredToday' => round((float) $rows->sum('handed_out_today_amount'), 2),
            'currentPeriodText' => $currentPeriodText,
            'selectedDate' => $selectedAnchor,
            'maxSelectableDate' => $maxAnchor,
            'isViewingTodayBusinessDay' => $isViewingTodayBusinessDay,
            'seesAllBranches' => $wantsAllBranches,
            'canFilterBranches' => $canFilterBranches && $wantsAllBranches,
            'branches' => $branchOptions->values(),
            'selectedBranchId' => $selectedBranchId,
            'canManagePenalties' => auth()->user()?->can('employees.manage_penalties') ?? false,
        ]);
    }

    /**
     * عرض صفحة إضافة موظف جديد
     */
    public function create()
    {
        $this->abortUnlessCanAdministerEmployees();

        return Inertia::render('Admin/Employees/Create', [
            'employees' => Employee::where('is_active', true)->select('id', 'name')->orderBy('name')->get(),
            'attendanceGroups' => AttendanceGroup::select('id', 'name', 'max_present')->orderBy('name')->get(),
            'positions' => $this->positionOptions(),
            'canManagePositions' => auth()->user()?->can('employees.manage_positions') ?? false,
            'canManageAttendanceDependency' => auth()->user()?->can('employees.attendance_groups') ?? false,
            'canManageSchedule' => auth()->user()?->can('employees.attendance_settings') || auth()->user()?->can('employees.manage'),
            'canSetPayoutCap' => auth()->user()?->can('employees.set_payout_cap') ?? false,
        ]);
    }

    /**
     * حفظ موظف جديد
     */
    public function store(Request $request)
    {
        $this->abortUnlessCanAdministerEmployees();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'salary_type' => ['nullable', Rule::in([Employee::SALARY_TYPE_HOURLY, Employee::SALARY_TYPE_FIXED, Employee::SALARY_TYPE_DAILY])],
            'hourly_rate' => 'nullable|numeric|min:0',
            'hourly_payout_cap' => 'nullable|numeric|min:0',
            'fixed_salary' => 'nullable|numeric|min:0',
            'daily_salary' => 'nullable|numeric|min:0',
            'allowed_vacation_days' => 'nullable|integer|min:0|max:31',
            'phone' => 'nullable|string|max:20',
            'position' => $this->positionValidationRule(),
            'notes' => 'nullable|string',
            'attendance_dependency_employee_id' => 'nullable|exists:employees,id',
            'attendance_group_id' => 'nullable|exists:attendance_groups,id',
            'attendance_group_code' => 'nullable|string|max:100',
            'attendance_group_max_present' => 'nullable|integer|min:1|max:20',
            'expected_checkin_time' => 'nullable|date_format:H:i',
            'expected_checkout_time' => 'nullable|date_format:H:i',
            'grace_minutes' => 'nullable|integer|min:0|max:120',
            'late_deductions_enabled' => 'boolean',
            'use_weekly_schedule' => 'boolean',
            'work_schedules' => 'nullable|array',
            'work_schedules.*.day_of_week' => 'required|integer|min:0|max:6',
            'work_schedules.*.is_working' => 'boolean',
            'work_schedules.*.expected_checkin_time' => 'nullable|date_format:H:i',
            'work_schedules.*.expected_checkout_time' => 'nullable|date_format:H:i',
            'work_schedules.*.grace_minutes' => 'nullable|integer|min:0|max:120',
        ]);

        $validated = $this->normalizeSalaryFields($validated, $request);
        $validated['position'] = $this->normalizePositionValue($validated['position'] ?? null);

        if (! (auth()->user()?->can('employees.manage') ?? false)) {
            unset($validated['expected_checkin_time'], $validated['expected_checkout_time'], $validated['grace_minutes'], $validated['late_deductions_enabled'], $validated['use_weekly_schedule'], $validated['work_schedules']);
            unset($validated['salary_type'], $validated['fixed_salary'], $validated['daily_salary'], $validated['allowed_vacation_days']);
            $validated['salary_type'] = Employee::SALARY_TYPE_HOURLY;
            $validated['fixed_salary'] = null;
            $validated['daily_salary'] = null;
            $validated['allowed_vacation_days'] = 0;
        }

        if (! (auth()->user()?->can('employees.attendance_groups') ?? false)) {
            $validated['attendance_dependency_employee_id'] = null;
            $validated['attendance_group_id'] = null;
            $validated['attendance_group_code'] = null;
            $validated['attendance_group_max_present'] = null;
        }

        if (empty($validated['attendance_group_code'])) {
            $validated['attendance_group_code'] = null;
            $validated['attendance_group_max_present'] = null;
        }

        $useWeeklySchedule = $request->boolean('use_weekly_schedule');
        $workSchedules = $request->input('work_schedules', []);
        unset($validated['use_weekly_schedule'], $validated['work_schedules']);

        $employee = Employee::create($validated);
        $this->syncWorkSchedules($employee, $useWeeklySchedule, $workSchedules);

        return redirect()->route('admin.employees.index')
            ->with('success', 'تم إضافة الموظف بنجاح');
    }

    /**
     * عرض صفحة تعديل موظف
     */
    public function edit(Employee $employee)
    {
        $this->abortUnlessCanAdministerEmployees();

        $employee->load('workSchedules');

        return Inertia::render('Admin/Employees/Edit', [
            'employee' => array_merge($employee->toArray(), [
                'expected_checkin_time' => $employee->formattedExpectedCheckinTime(),
                'expected_checkout_time' => $employee->formattedExpectedCheckoutTime(),
                'use_weekly_schedule' => $employee->usesWeeklySchedule(),
                'work_schedules' => $employee->getWorkSchedulesForForm(),
            ]),
            'employees' => Employee::where('is_active', true)
                ->where('id', '!=', $employee->id)
                ->select('id', 'name')
                ->orderBy('name')
                ->get(),
            'attendanceGroups' => AttendanceGroup::select('id', 'name', 'max_present')->orderBy('name')->get(),
            'positions' => $this->positionOptions($employee->position),
            'canManagePositions' => auth()->user()?->can('employees.manage_positions') ?? false,
            'canManageAttendanceDependency' => auth()->user()?->can('employees.attendance_groups') ?? false,
            'canManageSchedule' => auth()->user()?->can('employees.attendance_settings') || auth()->user()?->can('employees.manage'),
            'canSetPayoutCap' => auth()->user()?->can('employees.set_payout_cap') ?? false,
        ]);
    }

    /**
     * تحديث بيانات موظف
     */
    public function update(Request $request, Employee $employee)
    {
        $this->abortUnlessCanAdministerEmployees();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'salary_type' => ['nullable', Rule::in([Employee::SALARY_TYPE_HOURLY, Employee::SALARY_TYPE_FIXED, Employee::SALARY_TYPE_DAILY])],
            'hourly_rate' => 'nullable|numeric|min:0',
            'hourly_payout_cap' => 'nullable|numeric|min:0',
            'fixed_salary' => 'nullable|numeric|min:0',
            'daily_salary' => 'nullable|numeric|min:0',
            'allowed_vacation_days' => 'nullable|integer|min:0|max:31',
            'phone' => 'nullable|string|max:20',
            'position' => $this->positionValidationRule($employee->position),
            'notes' => 'nullable|string',
            'is_active' => 'boolean',
            'attendance_dependency_employee_id' => 'nullable|exists:employees,id|different:' . $employee->id,
            'attendance_group_id' => 'nullable|exists:attendance_groups,id',
            'attendance_group_code' => 'nullable|string|max:100',
            'attendance_group_max_present' => 'nullable|integer|min:1|max:20',
            'expected_checkin_time' => 'nullable|date_format:H:i',
            'expected_checkout_time' => 'nullable|date_format:H:i',
            'grace_minutes' => 'nullable|integer|min:0|max:120',
            'late_deductions_enabled' => 'boolean',
            'use_weekly_schedule' => 'boolean',
            'work_schedules' => 'nullable|array',
            'work_schedules.*.day_of_week' => 'required|integer|min:0|max:6',
            'work_schedules.*.is_working' => 'boolean',
            'work_schedules.*.expected_checkin_time' => 'nullable|date_format:H:i',
            'work_schedules.*.expected_checkout_time' => 'nullable|date_format:H:i',
            'work_schedules.*.grace_minutes' => 'nullable|integer|min:0|max:120',
        ]);

        $validated['position'] = $this->normalizePositionValue($validated['position'] ?? null);

        $canManageSalaryType = auth()->user()?->can('employees.manage') ?? false;
        if ($canManageSalaryType) {
            $validated = $this->normalizeSalaryFields($validated, $request);
        } else {
            unset($validated['salary_type'], $validated['fixed_salary'], $validated['daily_salary'], $validated['hourly_rate'], $validated['allowed_vacation_days']);
        }

        if (! $canManageSalaryType) {
            unset($validated['expected_checkin_time'], $validated['expected_checkout_time'], $validated['grace_minutes'], $validated['late_deductions_enabled'], $validated['use_weekly_schedule'], $validated['work_schedules']);
        }

        if (! (auth()->user()?->can('employees.attendance_groups') ?? false)) {
            unset($validated['attendance_dependency_employee_id']);
            unset($validated['attendance_group_id']);
            unset($validated['attendance_group_code']);
            unset($validated['attendance_group_max_present']);
        }

        if (array_key_exists('attendance_group_code', $validated) && empty($validated['attendance_group_code'])) {
            $validated['attendance_group_code'] = null;
            $validated['attendance_group_max_present'] = null;
        }

        $useWeeklySchedule = $request->boolean('use_weekly_schedule');
        $workSchedules = $request->input('work_schedules', []);
        unset($validated['use_weekly_schedule'], $validated['work_schedules']);

        $employee->update($validated);
        $this->syncWorkSchedules($employee, $useWeeklySchedule, $workSchedules);

        return redirect()->route('admin.employees.index')
            ->with('success', 'تم تحديث بيانات الموظف بنجاح');
    }

    /**
     * حذف موظف (سوبر أدمن فقط)
     */
    public function destroy(Request $request, Employee $employee)
    {
        abort_unless(auth()->user()?->can('employees.delete'), 403);

        if ($employee->isCurrentlyPresent()) {
            return redirect()->route('admin.employees.index', array_filter([
                'date' => $request->query('date'),
            ]))->with('error', 'لا يمكن حذف موظف حاضر حالياً. سجّل انصرافه أولاً.');
        }

        $employee->delete();

        return redirect()->route('admin.employees.index', array_filter([
            'date' => $request->query('date'),
        ]))->with('success', 'تم حذف الموظف بنجاح');
    }

    /**
     * تسجيل حضور موظف
     */
    public function checkin(Employee $employee)
    {
        $this->abortUnlessCanRecordAttendance();

        // التحقق من عدم وجود سجل حضور مفتوح لليوم الحالي
        if ($employee->isCurrentlyPresent()) {
            return response()->json([
                'success' => false,
                'message' => 'الموظف موجود بالفعل في العمل'
            ], 400);
        }

        $blockingEmployee = $employee->getAttendanceBlockingEmployee();
        if ($blockingEmployee) {
            return response()->json([
                'success' => false,
                'message' => "لا يمكن تسجيل حضور {$employee->name} الآن لأن {$blockingEmployee->name} ما زال في العمل.",
            ], 422);
        }

        $groupBlockMessage = $employee->getAttendanceGroupCapacityBlockMessage();
        if ($groupBlockMessage) {
            return response()->json([
                'success' => false,
                'message' => $groupBlockMessage,
            ], 422);
        }

        // إنشاء سجل حضور جديد
        $attendance = EmployeeAttendance::create([
            'employee_id' => $employee->id,
            'checkin_time' => Carbon::now(),
        ]);

        $employee->load('workSchedules');
        $lateResult = $this->lateDeductionService->applyOnCheckin($employee, $attendance);

        $pendingAppliedCount = 0;
        $pendingAppliedAmount = 0.0;
        if ($employee->isHourlySalary()) {
            $pending = $employee->getPendingManualDiscounts();
            $pendingAppliedCount = $pending->count();
            $pendingAppliedAmount = (float) $pending->sum('amount');
            $employee->applyPendingManualDiscountsToBusinessDay(
                Employee::businessDayAnchorFromNow(),
                $attendance->id
            );
        }

        // إعادة تحميل الموظف مع السجلات الجديدة
        $employee->refresh();

        // حساب الساعات والمبلغ المحدث
        $totalHours = $employee->getTodayHours();
        $totalAmount = $employee->getTodayAmount();
        $discountTotal = $employee->getTodayDiscountTotal();

        $response = [
            'success' => true,
            'message' => 'تم تسجيل الحضور بنجاح',
            'attendance' => $attendance->fresh(),
            'checkin_time' => $attendance->getFormattedCheckinTime(),
            'total_hours' => $totalHours,
            'total_amount' => $totalAmount,
            'today_discount_total' => $discountTotal,
            'late_minutes' => $lateResult['late_minutes'],
        ];

        if (($lateResult['late_minutes'] ?? 0) > 0 && ! empty($lateResult['is_first_checkin'])) {
            $response['message'] = "تم تسجيل الحضور — تأخير {$lateResult['late_minutes']} دقيقة";
        }

        if (! empty($lateResult['discount_created']) && $lateResult['discount']) {
            $response['auto_discount'] = [
                'amount' => (float) $lateResult['discount']->amount,
                'reason' => $lateResult['discount']->reason,
            ];
            $response['message'] .= " — تم خصم {$lateResult['discount']->amount} جنيه تلقائياً";
        }

        if ($pendingAppliedCount > 0) {
            $response['pending_discounts_applied'] = $pendingAppliedCount;
            $response['pending_discounts_amount'] = $pendingAppliedAmount;
            $response['message'] .= ' — تم تطبيق '.($pendingAppliedCount === 1 ? 'خصم معلّق' : "{$pendingAppliedCount} خصومات معلّقة");
        }

        return response()->json($response);
    }

    /**
     * تسجيل انصراف موظف
     */
    public function checkout(Employee $employee)
    {
        $this->abortUnlessCanRecordAttendance();

        // البحث عن سجل الحضور المفتوح
        $attendance = $employee->getCurrentAttendance();
        
        // إضافة logging للتشخيص
        \Log::info('Employee checkout attempt', [
            'employee_id' => $employee->id,
            'employee_name' => $employee->name,
            'is_present' => $employee->isCurrentlyPresent(),
            'current_attendance' => $attendance,
            'all_open_attendances' => $employee->attendanceRecords()->whereNull('checkout_time')->get()
        ]);
        
        if (!$attendance) {
            return response()->json([
                'success' => false,
                'message' => 'لا يوجد سجل حضور مفتوح لهذا الموظف'
            ], 400);
        }

        // تسجيل وقت الانصراف
        $attendance->checkout_time = Carbon::now();
        $attendance->calculateHoursAndAmount();
        $attendance->save();

        // إعادة تحميل الموظف مع السجلات الجديدة
        $employee->refresh();

        // حساب الساعات والمبلغ المحدث
        $totalHours = $employee->getTodayHours();
        $totalAmount = $employee->getTodayAmount();

        return response()->json([
            'success' => true,
            'message' => 'تم تسجيل الانصراف بنجاح',
            'attendance' => $attendance,
            'checkout_time' => $attendance->getFormattedCheckoutTime(),
            'total_hours' => $totalHours,
            'total_amount' => $totalAmount,
        ]);
    }

    /**
     * عرض تقرير حضور موظف
     */
    public function report(Employee $employee, Request $request)
    {
        $dateFrom = $request->input('date_from', Carbon::now()->startOfMonth()->toDateString());
        $dateTo = $request->input('date_to', Carbon::now()->endOfMonth()->toDateString());

        $attendances = $employee->attendanceRecords()
            ->whereNotNull('checkout_time')
            ->whereBetween('checkin_time', [$dateFrom, $dateTo])
            ->orderBy('checkin_time', 'desc')
            ->get();

        $totalHours = $employee->getHoursForPeriod($dateFrom, $dateTo);
        $totalAmount = $employee->getAmountForPeriod($dateFrom, $dateTo);

        return Inertia::render('Admin/Employees/Report', [
            'employee' => $employee,
            'attendances' => $attendances,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'totalHours' => $totalHours,
            'totalAmount' => $totalAmount,
        ]);
    }

    /**
     * عرض صفحة حاسبة الرواتب
     */
    public function salaryCalculator()
    {
        $this->abortUnlessCanPayEmployeeSalary();

        $employees = Employee::where('is_active', true)->get();

        return Inertia::render('Admin/Employees/SalaryCalculator', [
            'employees' => $employees,
        ]);
    }

    /**
     * حساب راتب موظف لفترة محددة (من 7 صباحاً إلى 7 صباحاً للوم التالي)
     */
    public function calculateSalary(Employee $employee, Request $request)
    {
        $this->abortUnlessCanPayEmployeeSalary();

        $request->validate([
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        // تحويل التواريخ إلى فترات زمنية (7 صباحاً إلى 7 صباحاً للوم التالي)
        $startDateTime = Carbon::parse($dateFrom)->setTime(7, 0, 0);
        $endDateTime = Carbon::parse($dateTo)->addDay()->setTime(7, 0, 0);

        // البحث عن سجلات الحضور في الفترة المحددة (جميع السجلات)
        $attendances = $employee->attendanceRecords()
            ->whereBetween('checkin_time', [$startDateTime, $endDateTime])
            ->orderBy('checkin_time', 'asc')
            ->get();

        $totalHours = 0;
        $totalAmount = 0;
        $totalBaseAmount = 0;
        $totalDiscounts = 0;
        $dailyDetails = [];

        // تجميع البيانات حسب اليوم
        $currentDate = Carbon::parse($dateFrom);
        $endDate = Carbon::parse($dateTo);

        while ($currentDate <= $endDate) {
            $dayStart = $currentDate->copy()->setTime(7, 0, 0);
            $dayEnd = $currentDate->copy()->addDay()->setTime(7, 0, 0);

            // البحث عن سجلات الحضور لهذا اليوم
            $dayAttendances = $attendances->filter(function ($attendance) use ($dayStart, $dayEnd) {
                $checkinTime = Carbon::parse($attendance->checkin_time);
                return $checkinTime >= $dayStart && $checkinTime < $dayEnd;
            })->sortBy('checkin_time'); // ترتيب السجلات حسب وقت الحضور

            $dayHours = 0;
            $dayAmount = 0;
            $dayRecords = [];

            foreach ($dayAttendances as $attendance) {
                $checkinTime = Carbon::parse($attendance->checkin_time);
                
                // تحديد وقت الانصراف
                if ($attendance->checkout_time) {
                    $checkoutTime = Carbon::parse($attendance->checkout_time);
                } else {
                    // إذا لم يكن هناك وقت انصراف، نستخدم الوقت الحالي أو نهاية اليوم
                    $checkoutTime = Carbon::now();
                    if ($checkoutTime > $dayEnd) {
                        $checkoutTime = $dayEnd;
                    }
                }

                // التأكد من أن وقت الانصراف لا يتجاوز نهاية اليوم
                if ($checkoutTime > $dayEnd) {
                    $checkoutTime = $dayEnd;
                }

                // التأكد من أن وقت الحضور لا يسبق بداية اليوم
                if ($checkinTime < $dayStart) {
                    $checkinTime = $dayStart;
                }

                // التأكد من أن وقت الحضور لا يتجاوز وقت الانصراف
                if ($checkinTime >= $checkoutTime) {
                    continue; // تخطي هذا السجل إذا كان وقت الحضور بعد أو يساوي وقت الانصراف
                }

                $hours = $checkinTime->diffInHours($checkoutTime, true);
                $amount = $employee->isDailySalary() ? 0 : $hours * $employee->hourly_rate;

                // تجاهل السجلات التي لا تحتوي على ساعات عمل
                if ($hours <= 0) {
                    continue;
                }

                $dayHours += $hours;
                $dayAmount += $amount;

                $dayRecords[] = [
                    'checkin_time' => $checkinTime->format('H:i'),
                    'checkout_time' => $checkoutTime->format('H:i'),
                    'hours' => round($hours, 2),
                    'amount' => round($amount, 2),
                    'is_completed' => $attendance->checkout_time !== null,
                ];
            }

            if ($employee->isDailySalary()) {
                $dayAmount = $dayAttendances->isNotEmpty() ? (float) $employee->daily_salary : 0;
            }

            // حساب الخصومات لهذا اليوم
            $dateString = $currentDate->format('Y-m-d');
            $dayDiscounts = $employee->discounts()
                ->where('discount_date', $dateString)
                ->get();
            $dayDiscountTotal = $dayDiscounts->sum('amount');
            
            // خصم الخصومات من المبلغ اليومي ثم تطبيق سقف القبض إن وُجد
            $dayAmountBeforeCap = max(0, $dayAmount - $dayDiscountTotal);
            $dayAmountAfterDiscount = $employee->capHourlyPayout($dayAmountBeforeCap);
            $payoutCap = $employee->hourlyPayoutCapAmount();

            $totalHours += $dayHours;
            $totalAmount += $dayAmountAfterDiscount; // استخدام المبلغ بعد الخصم في الإجمالي
            $totalBaseAmount += $dayAmount; // المبلغ الأصلي قبل الخصم
            $totalDiscounts += $dayDiscountTotal; // إجمالي الخصومات

            // البحث عن حالة تسليم الراتب لهذا اليوم
            $salaryDelivery = $employee->getSalaryDeliveryForDate($dateString);
            
            $dailyDetails[] = [
                'date' => $dateString,
                'date_arabic' => $currentDate->format('d/m/Y'),
                'day_name' => $currentDate->locale('ar')->dayName,
                'hours' => round($dayHours, 2),
                'amount' => round($dayAmountAfterDiscount, 2), // المبلغ بعد الخصم وسقف القبض
                'base_amount' => round($dayAmount, 2), // المبلغ الأصلي قبل الخصم
                'amount_before_cap' => round($dayAmountBeforeCap, 2),
                'payout_cap' => $payoutCap,
                'cap_applied' => $payoutCap !== null && $dayAmountBeforeCap > $payoutCap,
                'discounts' => $dayDiscounts->map(function ($discount) {
                    return [
                        'id' => $discount->id,
                        'amount' => $discount->amount,
                        'reason' => $discount->reason,
                        'source' => $discount->source ?? 'manual',
                        'is_automatic' => ($discount->source ?? 'manual') === 'late_rule',
                        'created_at' => $discount->created_at->format('Y-m-d H:i:s'),
                    ];
                })->toArray(),
                'discount_total' => round($dayDiscountTotal, 2),
                'records' => $dayRecords,
                'has_records' => $employee->isDailySalary()
                    ? $dayAttendances->isNotEmpty()
                    : count($dayRecords) > 0,
                'delivery_status' => $salaryDelivery ? [
                    'is_delivered' => $salaryDelivery->isDelivered(),
                    'status' => $salaryDelivery->status,
                    'status_text' => $salaryDelivery->status_text,
                    'delivered_at' => $salaryDelivery->delivered_at_formatted,
                    'delivered_amount' => $salaryDelivery->total_amount
                ] : null,
            ];

            $currentDate->addDay();
        }

        $periodDiscounts = $employee->discounts()
            ->whereBetween('discount_date', [$dateFrom, $dateTo])
            ->orderBy('discount_date')
            ->orderBy('created_at')
            ->get();

        $automaticDiscounts = $periodDiscounts->where('source', 'late_rule');
        $manualDiscounts = $periodDiscounts->where('source', '!=', 'late_rule');

        $discountSummary = [
            'total' => round((float) $periodDiscounts->sum('amount'), 2),
            'count' => $periodDiscounts->count(),
            'automatic_total' => round((float) $automaticDiscounts->sum('amount'), 2),
            'automatic_count' => $automaticDiscounts->count(),
            'manual_total' => round((float) $manualDiscounts->sum('amount'), 2),
            'manual_count' => $manualDiscounts->count(),
            'days_with_discounts' => $periodDiscounts->pluck('discount_date')->unique()->count(),
            'items' => $periodDiscounts->map(function ($discount) {
                $date = Carbon::parse($discount->discount_date);

                return [
                    'id' => $discount->id,
                    'date' => $date->format('Y-m-d'),
                    'date_arabic' => $date->format('d/m/Y'),
                    'day_name' => $date->locale('ar')->dayName,
                    'amount' => round((float) $discount->amount, 2),
                    'reason' => $discount->reason,
                    'source' => $discount->source ?? 'manual',
                    'is_automatic' => ($discount->source ?? 'manual') === 'late_rule',
                    'created_at' => $discount->created_at->format('Y-m-d H:i'),
                ];
            })->values()->all(),
        ];

        $todayAnchor = Employee::businessDayAnchorFromNow();
        $todayDueAmount = $employee->getAmountForBusinessDayAnchor($todayAnchor);
        $handedOutToday = $employee->getAmountHandedOutDuringBusinessDay($todayAnchor);
        $todayDelivery = $employee->getSalaryDeliveryForDate($todayAnchor);

        return response()->json([
            'success' => true,
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'hourly_rate' => $employee->hourly_rate,
                'daily_salary' => $employee->daily_salary,
                'salary_type' => $employee->salary_type ?? Employee::SALARY_TYPE_HOURLY,
                'position' => $employee->position,
            ],
            'period' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'date_from_arabic' => Carbon::parse($dateFrom)->format('d/m/Y'),
                'date_to_arabic' => Carbon::parse($dateTo)->format('d/m/Y'),
            ],
            'summary' => [
                'total_hours' => round($totalHours, 2),
                'total_amount' => round($totalAmount, 2), // المبلغ بعد الخصم
                'total_base_amount' => round($totalBaseAmount, 2), // المبلغ الأصلي قبل الخصم
                'total_discounts' => round($totalDiscounts, 2), // إجمالي الخصومات
                'days_count' => count($dailyDetails),
                'days_with_records' => count(array_filter($dailyDetails, fn($day) => $day['has_records'])),
            ],
            'today_cash' => [
                'anchor_date' => $todayAnchor,
                'period_text' => Employee::periodTextForAnchorDate($todayAnchor),
                'due_today' => round($todayDueAmount, 2),
                'handed_out_today' => round($handedOutToday, 2),
                'today_salary_delivered' => $todayDelivery && $todayDelivery->isDelivered(),
            ],
            'discount_summary' => $discountSummary,
            'daily_details' => $dailyDetails,
            'debug_info' => [
                'total_attendances_found' => $attendances->count(),
                'period_start' => $startDateTime->format('Y-m-d H:i:s'),
                'period_end' => $endDateTime->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    /**
     * تسليم راتب موظف لليوم الحالي
     */
    public function deliverSalary(Employee $employee)
    {
        $this->abortUnlessCanPayEmployeeSalary();

        try {
            // التأكد من وجود ساعات عمل لليوم
            $todayHours = $employee->getTodayHours();
            $todayAmount = $employee->getTodayAmount();

            if (! $employee->hasPayableWorkOnBusinessDay(Employee::businessDayAnchorFromNow())) {
                return response()->json([
                    'success' => false,
                    'message' => $employee->isDailySalary()
                        ? 'لا يوجد حضور مسجّل لهذا الموظف اليوم'
                        : 'لا توجد ساعات عمل مسجلة لهذا الموظف اليوم',
                ], 400);
            }

            // إنشاء أو تحديث سجل تسليم الراتب
            $delivery = $employee->createOrUpdateTodayDelivery();

            // التحقق من حالة التسليم
            if ($delivery->isDelivered()) {
                return response()->json([
                    'success' => false,
                    'message' => 'تم تسليم راتب هذا الموظف مسبقاً'
                ], 400);
            }

            // تحديد الراتب كمسلم
            $delivery->markAsDelivered(auth()->id());

            return response()->json([
                'success' => true,
                'message' => 'تم تسليم الراتب بنجاح',
                'delivery' => [
                    'id' => $delivery->id,
                    'status' => $delivery->status,
                    'status_text' => $delivery->status_text,
                    'delivered_at' => $delivery->delivered_at_formatted,
                    'total_amount' => $delivery->total_amount,
                    'hours_worked' => $delivery->hours_worked
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء تسليم الراتب: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * إلغاء تسليم راتب موظف (إعادة الحالة إلى في الانتظار)
     */
    public function undoSalaryDelivery(Employee $employee)
    {
        $this->abortUnlessCanPayEmployeeSalary();

        try {
            $delivery = $employee->getTodayDeliveryStatus();

            if (!$delivery) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يوجد سجل راتب لهذا الموظف اليوم'
                ], 400);
            }

            if (!$delivery->isDelivered()) {
                return response()->json([
                    'success' => false,
                    'message' => 'راتب هذا الموظف لم يتم تسليمه بعد'
                ], 400);
            }

            // إعادة الحالة إلى في الانتظار
            $delivery->update([
                'status' => 'pending',
                'delivered_at' => null,
                'delivered_by' => null
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم إلغاء تسليم الراتب بنجاح',
                'delivery' => [
                    'id' => $delivery->id,
                    'status' => $delivery->status,
                    'status_text' => $delivery->status_text,
                    'total_amount' => $delivery->total_amount,
                    'hours_worked' => $delivery->hours_worked
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء إلغاء تسليم الراتب: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * تسليم راتب موظف ليوم محدد
     */
    public function deliverSalaryForDate(Employee $employee, Request $request)
    {
        $this->abortUnlessCanPayEmployeeSalary();

        $request->validate([
            'date' => 'required|date',
        ]);

        try {
            $date = Carbon::parse($request->input('date'))->toDateString();
            $hours = $employee->getHoursForBusinessDayAnchor($date);
            $amount = $employee->getAmountForBusinessDayAnchor($date);

            if (! $employee->hasPayableWorkOnBusinessDay($date)) {
                return response()->json([
                    'success' => false,
                    'message' => $employee->isDailySalary()
                        ? 'لا يوجد حضور مسجّل لهذا الموظف في هذا التاريخ'
                        : 'لا توجد ساعات عمل مسجلة لهذا الموظف في هذا التاريخ',
                ], 400);
            }

            $salaryDelivery = $employee->getSalaryDeliveryForDate($date);

            if ($salaryDelivery && $salaryDelivery->isDelivered()) {
                return response()->json([
                    'success' => false,
                    'message' => 'تم تسليم راتب هذا الموظف لهذا التاريخ مسبقاً'
                ], 400);
            }

            if (! $salaryDelivery) {
                $salaryDelivery = $employee->createSalaryDelivery($date, $hours, $amount);
            } else {
                $salaryDelivery->update([
                    'hours_worked' => $hours,
                    'hourly_rate' => $employee->recordedPayRate(),
                    'total_amount' => $amount,
                ]);
            }

            $salaryDelivery->markAsDelivered(auth()->id());

            return response()->json([
                'success' => true,
                'message' => 'تم تسليم راتب اليوم بنجاح',
                'delivery' => [
                    'id' => $salaryDelivery->id,
                    'date' => $salaryDelivery->salary_date,
                    'status' => $salaryDelivery->status,
                    'status_text' => $salaryDelivery->status_text,
                    'delivered_at' => $salaryDelivery->delivered_at_formatted,
                    'total_amount' => $salaryDelivery->total_amount,
                    'hours_worked' => $salaryDelivery->hours_worked
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء تسليم الراتب: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * إلغاء تسليم راتب موظف لتاريخ محدد
     */
    public function undoSalaryDeliveryForDate(Employee $employee, Request $request)
    {
        $this->abortUnlessCanPayEmployeeSalary();

        $request->validate([
            'date' => 'required|date',
        ]);

        try {
            $date = $request->input('date');
            $delivery = $employee->getSalaryDeliveryForDate($date);

            if (!$delivery) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يوجد سجل راتب لهذا الموظف في هذا التاريخ'
                ], 400);
            }

            if (!$delivery->isDelivered()) {
                return response()->json([
                    'success' => false,
                    'message' => 'راتب هذا الموظف لم يتم تسليمه في هذا التاريخ'
                ], 400);
            }

            // إعادة الحالة إلى في الانتظار
            $delivery->update([
                'status' => 'pending',
                'delivered_at' => null,
                'delivered_by' => null
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم إلغاء تسليم الراتب بنجاح',
                'delivery' => [
                    'id' => $delivery->id,
                    'date' => $delivery->salary_date,
                    'status' => $delivery->status,
                    'status_text' => $delivery->status_text,
                    'total_amount' => $delivery->total_amount,
                    'hours_worked' => $delivery->hours_worked
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء إلغاء تسليم الراتب: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * تسليم رواتب موظف لفترة محددة (كل الأيام غير المسلمة)
     */
    public function deliverSalaryForPeriod(Employee $employee, Request $request)
    {
        $this->abortUnlessCanPayEmployeeSalary();

        $request->validate([
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        try {
            $dateFrom = $request->input('date_from');
            $dateTo = $request->input('date_to');

            $deliveredDays = [];
            $skippedDays = [];
            $currentDate = Carbon::parse($dateFrom);
            $endDate = Carbon::parse($dateTo);

            while ($currentDate <= $endDate) {
                $dateString = $currentDate->format('Y-m-d');
                $dayHours = $employee->getHoursForBusinessDayAnchor($dateString);
                $dayAmount = $employee->getAmountForBusinessDayAnchor($dateString);

                if ($employee->hasPayableWorkOnBusinessDay($dateString)) {
                    $salaryDelivery = $employee->getSalaryDeliveryForDate($dateString);

                    if (! $salaryDelivery) {
                        $salaryDelivery = $employee->createSalaryDelivery($dateString, $dayHours, $dayAmount);
                    }

                    if (! $salaryDelivery->isDelivered()) {
                        $salaryDelivery->update([
                            'hours_worked' => $dayHours,
                            'hourly_rate' => $employee->recordedPayRate(),
                            'total_amount' => $dayAmount,
                        ]);

                        $salaryDelivery->markAsDelivered(auth()->id());

                        $deliveredDays[] = [
                            'date' => $dateString,
                            'date_arabic' => $currentDate->format('d/m/Y'),
                            'hours' => round($dayHours, 2),
                            'amount' => round($dayAmount, 2),
                        ];
                    } else {
                        $skippedDays[] = [
                            'date' => $dateString,
                            'date_arabic' => $currentDate->format('d/m/Y'),
                            'reason' => 'تم تسليمه مسبقاً',
                        ];
                    }
                }

                $currentDate->addDay();
            }

            $totalDelivered = count($deliveredDays);
            $totalAmount = array_sum(array_column($deliveredDays, 'amount'));

            return response()->json([
                'success' => true,
                'message' => "تم تسليم رواتب {$totalDelivered} أيام بإجمالي " . number_format($totalAmount, 2),
                'delivered_days' => $deliveredDays,
                'skipped_days' => $skippedDays,
                'summary' => [
                    'total_days_delivered' => $totalDelivered,
                    'total_days_skipped' => count($skippedDays),
                    'total_amount_delivered' => $totalAmount
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء تسليم الرواتب: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * إضافة خصم لموظف لليوم الحالي
     */
    public function addDiscount(Employee $employee, Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'nullable|string|max:1000',
            'discount_date' => 'nullable|date_format:Y-m-d',
        ]);

        try {
            $maxAnchor = Employee::businessDayAnchorFromNow();
            $targetDate = isset($validated['discount_date'])
                ? Carbon::parse($validated['discount_date'])->toDateString()
                : $maxAnchor;

            if ($targetDate > $maxAnchor) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يمكن إضافة خصم لتاريخ بعد يوم العمل الحالي.',
                ], 422);
            }

            $carriedOver = false;
            $carryAmount = 0.0;
            if ($employee->isFixedSalary()) {
                $monthKey = Carbon::parse($targetDate)->format('Y-m');
                $summaryBefore = $employee->getFixedSalaryMonthSummary($monthKey);
                $remainingBefore = (float) $summaryBefore['remaining'];
                $amount = (float) $request->amount;
                if ($amount > $remainingBefore + 0.0001) {
                    $carriedOver = true;
                    $carryAmount = round($amount - $remainingBefore, 2);
                }
            }

            $isPending = false;
            $discountDate = $targetDate;
            if ($employee->isHourlySalary()) {
                $hasAttendance = $employee->getAttendanceRecordsForBusinessDayAnchor($targetDate)->isNotEmpty();
                if (! $hasAttendance) {
                    $discountDate = null;
                    $isPending = true;
                }
            }

            // إنشاء سجل الخصم
            $discount = EmployeeDiscount::create([
                'employee_id' => $employee->id,
                'discount_date' => $discountDate,
                'amount' => $request->amount,
                'reason' => $request->reason,
                'source' => EmployeeDiscount::SOURCE_MANUAL,
                'created_by' => auth()->id(),
            ]);

            // إعادة تحميل الموظف مع السجلات الجديدة
            $employee->refresh();

            // حساب المبلغ المحدث بعد الخصم لنفس يوم العمل
            $todayAmount = $employee->getAmountForBusinessDayAnchor($targetDate);
            $discountTotal = $employee->getDiscountTotalForBusinessDayAnchor($targetDate);
            $fixedSalaryMonth = $employee->isFixedSalary()
                ? $employee->getFixedSalaryMonthSummary(Carbon::parse($targetDate)->format('Y-m'))
                : null;

            if ($isPending) {
                $message = 'تم حفظ الخصم معلّقاً. سيُطبَّق مع أول سجل حضور قادم.';
            } elseif ($carriedOver) {
                $message = sprintf(
                    'تم إضافة الخصم بنجاح. المتبقي هذا الشهر كان %.2f والجاري ترحيل %.2f للشهر التالي.',
                    max(0, (float) $request->amount - $carryAmount),
                    $carryAmount
                );
            } else {
                $message = 'تم إضافة الخصم بنجاح';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'is_pending' => $isPending,
                'carried_over' => $carriedOver,
                'carry_amount' => $carryAmount,
                'discount' => [
                    'id' => $discount->id,
                    'amount' => $discount->amount,
                    'reason' => $discount->reason,
                    'discount_date' => $discount->discount_date,
                    'created_at' => $discount->created_at->format('Y-m-d H:i:s'),
                ],
                'employee' => [
                    'today_amount' => $todayAmount,
                    'today_discount_total' => $discountTotal,
                    'fixed_salary_month' => $fixedSalaryMonth,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء إضافة الخصم: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * سحب جزء من الراتب الثابت (متاح للكاشير والمدير والسوبر أدمن)
     */
    public function withdrawSalary(Employee $employee, Request $request)
    {
        $this->abortUnlessCanPayEmployeeSalary();

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $withdrawal = $this->withdrawalService->withdraw(
                $employee,
                (float) $validated['amount'],
                $validated['notes'] ?? null
            );

            $employee->refresh();
            $summary = $employee->getFixedSalaryMonthSummary($withdrawal->year_month);

            return response()->json([
                'success' => true,
                'message' => 'تم تسجيل المسحوب بنجاح وإضافته للمصروفات',
                'withdrawal' => [
                    'id' => $withdrawal->id,
                    'amount' => (float) $withdrawal->amount,
                    'withdrawal_date' => $withdrawal->withdrawal_date->toDateString(),
                    'notes' => $withdrawal->notes,
                    'expense_id' => $withdrawal->expense_id,
                ],
                'fixed_salary_month' => $this->salarySummaryForViewer($summary),
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'تعذر تسجيل المسحوب',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء تسجيل المسحوب: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * ملخص راتب الشهر الثابت (للواجهة قبل السحب)
     */
    public function fixedSalaryMonthSummary(Employee $employee, Request $request)
    {
        $this->abortUnlessCanPayEmployeeSalary();
        abort_unless($employee->isFixedSalary(), 422, 'متاح فقط لموظفي الراتب الثابت.');

        $request->validate([
            'month' => 'nullable|date_format:Y-m',
        ]);

        $yearMonth = $request->input('month') ?: Carbon::now()->format('Y-m');

        $summary = $employee->getFixedSalaryMonthSummary($yearMonth);

        return response()->json([
            'success' => true,
            'fixed_salary_month' => $this->salarySummaryForViewer($summary),
        ]);
    }

    /**
     * تقرير مسحوبات الرواتب الثابتة (مدير / سوبر أدمن)
     */
    public function salaryWithdrawals(Request $request)
    {
        abort_unless(auth()->user()?->can('employees.manage'), 403);

        $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'employee_id' => 'nullable|integer|exists:employees,id',
        ]);

        $yearMonth = $request->input('month') ?: Carbon::now()->format('Y-m');
        [$year, $month] = array_map('intval', explode('-', $yearMonth));
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();

        $fixedEmployees = Employee::query()
            ->where('salary_type', Employee::SALARY_TYPE_FIXED)
            ->where('is_active', true)
            ->when($request->filled('employee_id'), fn ($q) => $q->where('id', $request->integer('employee_id')))
            ->with('workSchedules')
            ->orderBy('name')
            ->get();

        $rows = $fixedEmployees->map(function (Employee $employee) use ($yearMonth, $start, $end) {
            $summary = $employee->getFixedSalaryMonthSummary($yearMonth);
            $withdrawals = $employee->salaryWithdrawals()
                ->where('year_month', $yearMonth)
                ->with(['createdBy:id,name', 'expense:id,description,expense_date'])
                ->orderByDesc('withdrawal_date')
                ->orderByDesc('id')
                ->get()
                ->map(fn (EmployeeSalaryWithdrawal $w) => [
                    'id' => $w->id,
                    'amount' => (float) $w->amount,
                    'withdrawal_date' => $w->withdrawal_date->toDateString(),
                    'notes' => $w->notes,
                    'created_by_name' => optional($w->createdBy)->name,
                    'created_at' => optional($w->created_at)?->toDateTimeString(),
                    'expense_id' => $w->expense_id,
                ]);

            $discounts = $employee->discounts()
                ->whereDate('discount_date', '>=', $start->toDateString())
                ->whereDate('discount_date', '<=', $end->toDateString())
                ->orderByDesc('discount_date')
                ->get()
                ->map(fn (EmployeeDiscount $d) => [
                    'id' => $d->id,
                    'amount' => (float) $d->amount,
                    'discount_date' => Carbon::parse($d->discount_date)->toDateString(),
                    'reason' => $d->reason,
                    'source' => $d->source,
                ]);

            $attendanceSummary = $employee->getMonthlyAttendanceSummary($yearMonth);

            return [
                'id' => $employee->id,
                'name' => $employee->name,
                'position' => $employee->position,
                'fixed_salary' => $summary['fixed_salary'],
                'allowed_vacation_days' => $attendanceSummary['allowed_vacation_days'],
                'withdrawals_total' => $summary['withdrawals_total'],
                'discounts_total' => $summary['discounts_total'],
                'opening_debt' => $summary['opening_debt'],
                'opening_debt_raw' => $summary['opening_debt_raw'],
                'opening_debt_waived' => $summary['opening_debt_waived'],
                'closing_debt' => $summary['closing_debt'],
                'closing_debt_raw' => $summary['closing_debt_raw'],
                'closing_debt_waived' => $summary['closing_debt_waived'],
                'remaining' => $summary['remaining'],
                'withdrawable_now' => $summary['withdrawable_now'],
                'withdraw_limit_enabled' => $summary['withdraw_limit_enabled'],
                'early_withdraw_percent' => $summary['early_withdraw_percent'],
                'early_withdraw_cap' => $summary['early_withdraw_cap'],
                'early_withdraw_remaining' => $summary['early_withdraw_remaining'],
                'full_unlock_day' => $summary['full_unlock_day'],
                'fully_unlocked' => $summary['fully_unlocked'],
                'withdrawals_count' => $summary['withdrawals_count'],
                'withdrawals' => $withdrawals,
                'discounts' => $discounts,
                'absence_days_count' => $attendanceSummary['absence_days_count'],
                'excess_absence_days' => $attendanceSummary['excess_absence_days'],
                'daily_salary_rate' => $attendanceSummary['daily_salary_rate'],
                'absence_deduction_amount' => $attendanceSummary['absence_deduction_amount'],
                'absence_dates' => $attendanceSummary['absence_dates'],
                'daily_log' => $attendanceSummary['daily_log'],
            ];
        })->values();

        return Inertia::render('Admin/Employees/SalaryWithdrawals', [
            'month' => $yearMonth,
            'employees' => $rows,
            'totals' => [
                'fixed_salary' => round($rows->sum('fixed_salary'), 2),
                'withdrawals_total' => round($rows->sum('withdrawals_total'), 2),
                'discounts_total' => round($rows->sum('discounts_total'), 2),
                'opening_debt' => round($rows->sum('opening_debt'), 2),
                'closing_debt' => round($rows->sum('closing_debt'), 2),
                'remaining' => round($rows->sum('remaining'), 2),
            ],
            'employeeFilterOptions' => Employee::where('salary_type', Employee::SALARY_TYPE_FIXED)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'selectedEmployeeId' => $request->integer('employee_id') ?: null,
            'canClearDebtCarryover' => auth()->user()?->can('employees.delete') ?? false,
            'canManagePenalties' => auth()->user()?->can('employees.manage_penalties') ?? false,
        ]);
    }

    /**
     * إزالة/استعادة ترحيل دين الراتب الثابت (سوبر أدمن فقط).
     */
    public function manageFixedSalaryDebtCarryover(Employee $employee, Request $request)
    {
        abort_unless(auth()->user()?->can('employees.delete'), 403);
        abort_unless($employee->isFixedSalary(), 422, 'متاح فقط لموظفي الراتب الثابت.');

        $validated = $request->validate([
            'year_month' => 'required|date_format:Y-m',
            'kind' => ['required', Rule::in(['opening', 'closing'])],
            'action' => ['required', Rule::in(['clear', 'restore'])],
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            if ($validated['action'] === 'clear') {
                $employee->waiveFixedSalaryDebt(
                    $validated['year_month'],
                    $validated['kind'],
                    $validated['notes'] ?? null,
                    auth()->id()
                );
                $message = $validated['kind'] === 'opening'
                    ? 'تم إزالة المرحّل السابق لهذا الشهر'
                    : 'تم إزالة الترحيل اللاحق لهذا الشهر';
            } else {
                $deleted = $employee->restoreFixedSalaryDebt($validated['year_month'], $validated['kind']);
                if (! $deleted) {
                    return response()->json([
                        'success' => false,
                        'message' => 'لا توجد إزالة ترحيل مسجّلة لاستعادتها.',
                    ], 422);
                }
                $message = $validated['kind'] === 'opening'
                    ? 'تم استعادة المرحّل السابق'
                    : 'تم استعادة الترحيل اللاحق';
            }

            $summary = $employee->getFixedSalaryMonthSummary($validated['year_month']);

            return response()->json([
                'success' => true,
                'message' => $message,
                'fixed_salary_month' => $summary,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'تعذر تنفيذ العملية',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * إلغاء مسحوب (مدير / سوبر أدمن) مع حذف المصروف المرتبط
     */
    public function cancelSalaryWithdrawal(Employee $employee, EmployeeSalaryWithdrawal $withdrawal)
    {
        abort_unless(auth()->user()?->can('employees.manage'), 403);

        if ((int) $withdrawal->employee_id !== (int) $employee->id) {
            return response()->json([
                'success' => false,
                'message' => 'المسحوب غير مرتبط بهذا الموظف.',
            ], 404);
        }

        try {
            $this->withdrawalService->cancel($withdrawal);
            $employee->refresh();
            $summary = $employee->getFixedSalaryMonthSummary(Carbon::now()->format('Y-m'));

            return response()->json([
                'success' => true,
                'message' => 'تم إلغاء المسحوب وحذف المصروف المرتبط به',
                'fixed_salary_month' => $summary,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء إلغاء المسحوب: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * إزالة خصم من موظف / إعفاء جزاء الغياب المجمع
     */
    public function removeDiscount(Employee $employee, EmployeeDiscount $discount)
    {
        abort_unless(auth()->user()?->can('employees.manage_penalties'), 403);

        if ((int) $discount->employee_id !== (int) $employee->id) {
            return response()->json([
                'success' => false,
                'message' => 'الخصم غير مرتبط بهذا الموظف.',
            ], 404);
        }

        try {
            $discountDate = $discount->discount_date
                ? Carbon::parse($discount->discount_date)->toDateString()
                : Employee::businessDayAnchorFromNow();
            $yearMonth = Carbon::parse($discountDate)->format('Y-m');
            $source = $discount->source;

            // خصم الغياب الشهري يُعاد توليده تلقائياً — نعفي أيام الغياب بدلاً من الحذف المباشر
            if ($source === EmployeeDiscount::SOURCE_ABSENCE_VACATION) {
                $attendance = $employee->getMonthlyAttendanceSummary($yearMonth);
                foreach ($attendance['absence_dates'] as $day) {
                    if (empty($day['waived'])) {
                        $employee->waiveAbsenceDay($day['date'], 'إزالة جزاء الغياب من صفحة المسحوبات');
                    }
                }
                $employee->syncAbsenceVacationDeduction($yearMonth);
            } else {
                $discount->delete();
            }

            $employee->refresh();
            $todayAmount = $employee->getAmountForBusinessDayAnchor($discountDate);
            $discountTotal = $employee->getDiscountTotalForBusinessDayAnchor($discountDate);

            return response()->json([
                'success' => true,
                'message' => $source === EmployeeDiscount::SOURCE_ABSENCE_VACATION
                    ? 'تم إعفاء أيام الغياب وإزالة جزاء الغياب'
                    : 'تم إزالة الخصم بنجاح',
                'employee' => [
                    'today_amount' => $todayAmount,
                    'today_discount_total' => $discountTotal,
                ],
                'fixed_salary_month' => $employee->isFixedSalary()
                    ? $employee->getFixedSalaryMonthSummary($yearMonth)
                    : null,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء إزالة الخصم: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * إعفاء / استعادة جزاء يوم غياب معيّن.
     */
    public function manageAbsenceDayPenalty(Employee $employee, Request $request)
    {
        abort_unless(auth()->user()?->can('employees.manage_penalties'), 403);
        abort_unless($employee->isFixedSalary(), 422, 'متاح فقط لموظفي الراتب الثابت.');

        $validated = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'action' => 'required|in:waive,restore',
            'notes' => 'nullable|string|max:1000',
        ]);

        $date = $validated['date'];
        $yearMonth = Carbon::parse($date)->format('Y-m');

        try {
            if ($validated['action'] === 'waive') {
                $employee->waiveAbsenceDay($date, $validated['notes'] ?? null);
                $message = 'تم إعفاء يوم الغياب من الجزاء';
            } else {
                $employee->restoreAbsenceDayPenalty($date);
                $message = 'تم استعادة احتساب يوم الغياب في الجزاء';
            }

            $employee->syncAbsenceVacationDeduction($yearMonth);

            return response()->json([
                'success' => true,
                'message' => $message,
                'attendance' => $employee->getMonthlyAttendanceSummary($yearMonth),
                'fixed_salary_month' => $employee->getFixedSalaryMonthSummary($yearMonth),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'تعذر تحديث جزاء الغياب: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * إضافة/تعديل/حذف بيانات الموظفين للمدير والسوبر أدمن فقط.
     */
    private function abortUnlessCanAdministerEmployees(): void
    {
        abort_unless(auth()->user()?->can('employees.manage'), 403);
    }

    /**
     * تسليم الراتب والمسحوبات ليست من مهام مسؤول الموظفين.
     */
    private function abortUnlessCanPayEmployeeSalary(): void
    {
        abort_unless(auth()->user()?->can('employees.salaries'), 403);
    }

    private function abortUnlessCanRecordAttendance(): void
    {
        abort_if(
            auth()->user()?->isHrOnly(),
            403,
            'مسؤول الموظفين يمكنه إضافة خصم فقط، بدون تسجيل حضور أو انصراف.'
        );
    }

    /**
     * أرقام الراتب لا تُعرض في قائمة الموظفين لأي دور.
     * المدير والسوبر أدمن يطّلعان عليها من صفحة مسحوبات الرواتب فقط.
     */
    private function viewerCanSeeSalaryAmountsOnIndex(): bool
    {
        return false;
    }

    /**
     * إخفاء أرقام الراتب المتبقية/المتاح عن الكاشير في استجابات السحب.
     */
    private function salarySummaryForViewer(array $summary): array
    {
        $user = auth()->user();
        $hideAmounts = $user
            && ! $user->can('employees.manage');

        if (! $hideAmounts) {
            return $summary;
        }

        foreach ([
            'fixed_salary',
            'withdrawals_total',
            'discounts_total',
            'opening_debt',
            'opening_debt_raw',
            'closing_debt',
            'closing_debt_raw',
            'remaining',
            'early_withdraw_cap',
            'early_withdraw_remaining',
            'withdrawable_now',
        ] as $key) {
            if (array_key_exists($key, $summary)) {
                $summary[$key] = null;
            }
        }

        return $summary;
    }

    /**
     * توحيد حقول نوع الراتب قبل الحفظ.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalizeSalaryFields(array $validated, Request $request): array
    {
        $salaryType = $validated['salary_type'] ?? Employee::SALARY_TYPE_HOURLY;
        $validated['salary_type'] = $salaryType;

        if ($salaryType === Employee::SALARY_TYPE_FIXED) {
            if (! $request->filled('fixed_salary') || (float) $request->input('fixed_salary') <= 0) {
                throw ValidationException::withMessages([
                    'fixed_salary' => 'الراتب الشهري الثابت مطلوب ويجب أن يكون أكبر من صفر.',
                ]);
            }
            $validated['fixed_salary'] = (float) $request->input('fixed_salary');
            $validated['daily_salary'] = null;
            $validated['hourly_rate'] = $request->filled('hourly_rate')
                ? (float) $request->input('hourly_rate')
                : 0;
            $validated['allowed_vacation_days'] = max(0, min(31, (int) ($request->input('allowed_vacation_days') ?? 0)));
        } elseif ($salaryType === Employee::SALARY_TYPE_DAILY) {
            if (! $request->filled('daily_salary') || (float) $request->input('daily_salary') <= 0) {
                throw ValidationException::withMessages([
                    'daily_salary' => 'القبض اليومي الثابت مطلوب ويجب أن يكون أكبر من صفر.',
                ]);
            }
            $validated['daily_salary'] = round((float) $request->input('daily_salary'), 2);
            $validated['hourly_rate'] = 0;
            $validated['fixed_salary'] = null;
            $validated['allowed_vacation_days'] = 0;
        } else {
            if (! $request->filled('hourly_rate') || (float) $request->input('hourly_rate') < 0) {
                throw ValidationException::withMessages([
                    'hourly_rate' => 'سعر الساعة مطلوب للموظفين بنظام الساعات.',
                ]);
            }
            $validated['hourly_rate'] = (float) $request->input('hourly_rate');
            $validated['fixed_salary'] = null;
            $validated['daily_salary'] = null;
            $validated['allowed_vacation_days'] = 0;
        }

        $validated = $this->applyHourlyPayoutCapInput($validated, $request);

        return $validated;
    }

    /**
     * سقف القبض يُحفظ فقط لمن لديه الصلاحية، ويُلغى مع الراتب الثابت.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function applyHourlyPayoutCapInput(array $validated, Request $request): array
    {
        $salaryType = $validated['salary_type'] ?? Employee::SALARY_TYPE_HOURLY;

        if ($salaryType === Employee::SALARY_TYPE_FIXED || $salaryType === Employee::SALARY_TYPE_DAILY) {
            $validated['hourly_payout_cap'] = null;

            return $validated;
        }

        if (! (auth()->user()?->can('employees.set_payout_cap') ?? false)) {
            unset($validated['hourly_payout_cap']);

            return $validated;
        }

        if (! $request->filled('hourly_payout_cap')) {
            $validated['hourly_payout_cap'] = null;

            return $validated;
        }

        $validated['hourly_payout_cap'] = round((float) $request->input('hourly_payout_cap'), 2);

        return $validated;
    }

    /**
     * @param  array<int, array<string, mixed>>  $workSchedules
     */
    private function syncWorkSchedules(Employee $employee, bool $useWeeklySchedule, array $workSchedules): void
    {
        if (! $useWeeklySchedule) {
            $employee->workSchedules()->delete();

            return;
        }

        $submittedDays = collect($workSchedules)->pluck('day_of_week')->all();

        foreach ($workSchedules as $row) {
            $employee->workSchedules()->updateOrCreate(
                ['day_of_week' => (int) $row['day_of_week']],
                [
                    'is_working' => (bool) ($row['is_working'] ?? false),
                    'expected_checkin_time' => ! empty($row['expected_checkin_time']) ? $row['expected_checkin_time'] : null,
                    'expected_checkout_time' => ! empty($row['expected_checkout_time']) ? $row['expected_checkout_time'] : null,
                    'grace_minutes' => isset($row['grace_minutes']) && $row['grace_minutes'] !== '' && $row['grace_minutes'] !== null
                        ? (int) $row['grace_minutes']
                        : null,
                ]
            );
        }

        $employee->workSchedules()
            ->whereNotIn('day_of_week', $submittedDays)
            ->delete();
    }

    /**
     * @return list<string>
     */
    private function positionOptions(?string $currentPosition = null): array
    {
        $names = EmployeePosition::query()
            ->orderBy('name')
            ->pluck('name')
            ->map(fn ($name) => (string) $name)
            ->all();

        $current = $this->normalizePositionValue($currentPosition);
        if ($current !== null && ! in_array($current, $names, true)) {
            array_unshift($names, $current);
        }

        return $names;
    }

    /**
     * @return array<int, mixed>
     */
    private function positionValidationRule(?string $allowLegacy = null): array
    {
        $tenantId = (int) (auth()->user()?->tenant_id ?? 0);
        $allowed = EmployeePosition::query()->pluck('name')->all();
        $legacy = $this->normalizePositionValue($allowLegacy);
        if ($legacy !== null) {
            $allowed[] = $legacy;
        }

        return [
            'required',
            'string',
            'max:255',
            function (string $attribute, mixed $value, \Closure $fail) use ($allowed, $tenantId) {
                $normalized = $this->normalizePositionValue(is_string($value) ? $value : null);
                if ($normalized === null) {
                    $fail('الوظيفة مطلوبة.');

                    return;
                }
                if ($tenantId <= 0 || ! in_array($normalized, $allowed, true)) {
                    $fail('اختر وظيفة من القائمة المحددة.');
                }
            },
        ];
    }

    private function normalizePositionValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
} 