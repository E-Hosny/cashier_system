<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class Employee extends Model
{
    use BelongsToBranch;
    use BelongsToTenant;
    use HasFactory;

    public const SALARY_TYPE_HOURLY = 'hourly';
    public const SALARY_TYPE_FIXED = 'fixed';
    public const SALARY_TYPE_DAILY = 'daily';

    protected $fillable = [
        'name',
        'hourly_rate',
        'hourly_payout_cap',
        'salary_type',
        'fixed_salary',
        'daily_salary',
        'allowed_vacation_days',
        'is_active',
        'phone',
        'position',
        'notes',
        'expected_checkin_time',
        'expected_checkout_time',
        'grace_minutes',
        'late_deductions_enabled',
        'attendance_dependency_employee_id',
        'attendance_group_id',
        'attendance_group_code',
        'attendance_group_max_present',
        'tenant_id',
        'branch_id',
    ];

    protected $casts = [
        'hourly_rate' => 'decimal:2',
        'hourly_payout_cap' => 'decimal:2',
        'fixed_salary' => 'decimal:2',
        'daily_salary' => 'decimal:2',
        'allowed_vacation_days' => 'integer',
        'is_active' => 'boolean',
        'grace_minutes' => 'integer',
        'late_deductions_enabled' => 'boolean',
    ];

    protected static function booted()
    {
        static::bootBelongsToTenant();
        static::bootBelongsToBranch();
    }

    /**
     * علاقة مع سجلات الحضور والانصراف
     */
    public function attendanceRecords()
    {
        return $this->hasMany(EmployeeAttendance::class);
    }

    /**
     * علاقة مع سجلات تسليم الرواتب
     */
    public function salaryDeliveries()
    {
        return $this->hasMany(SalaryDelivery::class);
    }

    /**
     * علاقة مع الخصومات
     */
    public function discounts()
    {
        return $this->hasMany(EmployeeDiscount::class);
    }

    /**
     * مسحوبات الراتب الثابت
     */
    public function salaryWithdrawals()
    {
        return $this->hasMany(EmployeeSalaryWithdrawal::class);
    }

    public function fixedSalaryDebtWaivers()
    {
        return $this->hasMany(EmployeeFixedSalaryDebtWaiver::class);
    }

    public function absenceDayWaivers()
    {
        return $this->hasMany(EmployeeAbsenceDayWaiver::class);
    }

    public function isFixedSalary(): bool
    {
        return ($this->salary_type ?? self::SALARY_TYPE_HOURLY) === self::SALARY_TYPE_FIXED;
    }

    public function isDailySalary(): bool
    {
        return ($this->salary_type ?? self::SALARY_TYPE_HOURLY) === self::SALARY_TYPE_DAILY;
    }

    /**
     * راتب يُصرف مع الحضور: بالساعة، أو يوم ثابت مع تسجيل ساعات.
     */
    public function isHourlySalary(): bool
    {
        return ! $this->isFixedSalary();
    }

    public function recordedPayRate(): float
    {
        if ($this->isDailySalary()) {
            return round((float) $this->daily_salary, 2);
        }

        return round((float) $this->hourly_rate, 2);
    }

    public function hasAttendanceOnBusinessDay(string $anchorDate): bool
    {
        return $this->getAttendanceRecordsForBusinessDayAnchor($anchorDate)->isNotEmpty();
    }

    /**
     * هل لهذا اليوم حضور يستحق تسليمه (ساعات، أو حضور واحد في الراتب اليومي الثابت).
     */
    public function hasPayableWorkOnBusinessDay(string $anchorDate): bool
    {
        if ($this->isFixedSalary()) {
            return false;
        }

        if ($this->isDailySalary()) {
            return $this->hasAttendanceOnBusinessDay($anchorDate);
        }

        return $this->getHoursForBusinessDayAnchor($anchorDate) > 0;
    }

    /**
     * ملخص راتب الشهر للموظفين ذوي الراتب الثابت.
     * أي عجز (خصومات/مسحوبات أكبر من الراتب + مرحّل سابق) يُرحَّل كدين للشهر التالي.
     *
     * @return array{
     *   year_month: string,
     *   fixed_salary: float,
     *   withdrawals_total: float,
     *   discounts_total: float,
     *   opening_debt: float,
     *   opening_debt_raw: float,
     *   opening_debt_waived: bool,
     *   closing_debt: float,
     *   closing_debt_raw: float,
     *   closing_debt_waived: bool,
     *   remaining: float,
     *   withdrawals_count: int,
     *   withdraw_limit_enabled: bool,
     *   early_withdraw_percent: float|null,
     *   early_withdraw_cap: float|null,
     *   early_withdraw_remaining: float|null,
     *   full_unlock_day: int|null,
     *   fully_unlocked: bool,
     *   withdrawable_now: float,
     *   can_withdraw: bool
     * }
     */
    public function getFixedSalaryMonthSummary(?string $yearMonth = null, Carbon|string|null $asOf = null): array
    {
        $yearMonth = $yearMonth ?: Carbon::now()->format('Y-m');
        $asOf = $asOf ? Carbon::parse($asOf) : Carbon::now();

        if ($this->isFixedSalary()) {
            $this->syncAbsenceVacationDeduction($yearMonth);
        }

        [$year, $month] = array_map('intval', explode('-', $yearMonth));
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();

        $withdrawalsTotal = (float) $this->salaryWithdrawals()
            ->where('year_month', $yearMonth)
            ->sum('amount');

        $withdrawalsCount = (int) $this->salaryWithdrawals()
            ->where('year_month', $yearMonth)
            ->count();

        $discountsTotal = (float) $this->discounts()
            ->whereDate('discount_date', '>=', $start->toDateString())
            ->whereDate('discount_date', '<=', $end->toDateString())
            ->sum('amount');

        $fixedSalary = (float) ($this->fixed_salary ?? 0);
        $openingDebtRaw = $this->getFixedSalaryOpeningDebt($yearMonth);
        $openingDebtWaived = $this->hasFixedSalaryDebtWaiver($yearMonth, EmployeeFixedSalaryDebtWaiver::KIND_OPENING);
        $openingDebt = $openingDebtWaived ? 0.0 : $openingDebtRaw;

        $rawRemaining = $fixedSalary - $openingDebt - $discountsTotal - $withdrawalsTotal;
        $remaining = max(0, $rawRemaining);
        $closingDebtRaw = max(0, -$rawRemaining);
        $closingDebtWaived = $this->hasFixedSalaryDebtWaiver($yearMonth, EmployeeFixedSalaryDebtWaiver::KIND_CLOSING);
        $closingDebt = $closingDebtWaived ? 0.0 : $closingDebtRaw;

        $tenant = $this->relationLoaded('tenant')
            ? $this->tenant
            : ($this->tenant_id ? Tenant::query()->find($this->tenant_id) : null);

        $limitEnabled = (bool) ($tenant?->fixed_salary_withdraw_limit_enabled);
        $earlyPercent = $limitEnabled ? (float) ($tenant->fixed_salary_early_withdraw_percent ?? 0) : null;
        $unlockDay = $limitEnabled ? (int) ($tenant->fixed_salary_full_unlock_day ?? 29) : null;
        $earlyCap = $limitEnabled ? $tenant->fixedSalaryEarlyWithdrawCap($fixedSalary) : null;
        $earlyRemaining = $limitEnabled
            ? round(max(0, $earlyCap - $withdrawalsTotal), 2)
            : null;

        $fullyUnlocked = true;
        if ($limitEnabled && $tenant) {
            $asOfDay = $asOf->copy()->startOfDay();
            if ($asOfDay->gt($end)) {
                $fullyUnlocked = true;
            } elseif ($asOfDay->lt($start)) {
                $fullyUnlocked = false;
            } else {
                $probe = Carbon::create($year, $month, min($asOf->day, $end->day));
                $fullyUnlocked = $tenant->isFixedSalaryFullyUnlockedForDate($probe);
            }
        }

        $withdrawableNow = $fullyUnlocked
            ? round($remaining, 2)
            : round(min($remaining, (float) $earlyRemaining), 2);

        return [
            'year_month' => $yearMonth,
            'fixed_salary' => round($fixedSalary, 2),
            'withdrawals_total' => round($withdrawalsTotal, 2),
            'discounts_total' => round($discountsTotal, 2),
            'opening_debt' => round($openingDebt, 2),
            'opening_debt_raw' => round($openingDebtRaw, 2),
            'opening_debt_waived' => $openingDebtWaived,
            'closing_debt' => round($closingDebt, 2),
            'closing_debt_raw' => round($closingDebtRaw, 2),
            'closing_debt_waived' => $closingDebtWaived,
            'remaining' => round($remaining, 2),
            'withdrawals_count' => $withdrawalsCount,
            'withdraw_limit_enabled' => $limitEnabled,
            'early_withdraw_percent' => $earlyPercent,
            'early_withdraw_cap' => $earlyCap,
            'early_withdraw_remaining' => $earlyRemaining,
            'full_unlock_day' => $unlockDay,
            'fully_unlocked' => $fullyUnlocked,
            'withdrawable_now' => $withdrawableNow,
            'can_withdraw' => $withdrawableNow > 0.0001,
        ];
    }

    /**
     * دين مرحّل من الشهور السابقة (عجز الخصومات/المسحوبات عن الراتب).
     */
    public function getFixedSalaryOpeningDebt(string $yearMonth): float
    {
        if (! $this->isFixedSalary()) {
            return 0;
        }

        $targetStart = Carbon::parse($yearMonth.'-01')->startOfMonth();
        $ledgerStart = $this->fixedSalaryLedgerStartMonth();
        if ($ledgerStart->gte($targetStart)) {
            return 0;
        }

        $prevEnd = $targetStart->copy()->subDay();

        $discountsByMonth = $this->discounts()
            ->whereNotNull('discount_date')
            ->whereDate('discount_date', '>=', $ledgerStart->toDateString())
            ->whereDate('discount_date', '<=', $prevEnd->toDateString())
            ->get(['discount_date', 'amount'])
            ->groupBy(fn ($d) => Carbon::parse($d->discount_date)->format('Y-m'));

        $withdrawalsByMonth = $this->salaryWithdrawals()
            ->where('year_month', '>=', $ledgerStart->format('Y-m'))
            ->where('year_month', '<', $yearMonth)
            ->get(['year_month', 'amount'])
            ->groupBy('year_month');

        $waiversByMonth = $this->fixedSalaryDebtWaivers()
            ->where('year_month', '>=', $ledgerStart->format('Y-m'))
            ->where('year_month', '<', $yearMonth)
            ->get(['year_month', 'kind'])
            ->groupBy('year_month');

        $salary = (float) ($this->fixed_salary ?? 0);
        $debt = 0.0;
        $cursor = $ledgerStart->copy();

        while ($cursor->lt($targetStart)) {
            $ym = $cursor->format('Y-m');
            $monthDiscounts = (float) ($discountsByMonth->get($ym)?->sum('amount') ?? 0);
            $monthWithdrawals = (float) ($withdrawalsByMonth->get($ym)?->sum('amount') ?? 0);
            $monthWaivers = $waiversByMonth->get($ym) ?? collect();
            $openingWaived = $monthWaivers->contains('kind', EmployeeFixedSalaryDebtWaiver::KIND_OPENING);
            $closingWaived = $monthWaivers->contains('kind', EmployeeFixedSalaryDebtWaiver::KIND_CLOSING);

            $effectiveOpening = $openingWaived ? 0.0 : $debt;
            $raw = $salary - $effectiveOpening - $monthDiscounts - $monthWithdrawals;
            $debt = max(0, -$raw);
            if ($closingWaived) {
                $debt = 0.0;
            }
            $cursor->addMonth();
        }

        return round($debt, 2);
    }

    public function hasFixedSalaryDebtWaiver(string $yearMonth, string $kind): bool
    {
        return $this->fixedSalaryDebtWaivers()
            ->where('year_month', $yearMonth)
            ->where('kind', $kind)
            ->exists();
    }

    public function waiveFixedSalaryDebt(string $yearMonth, string $kind, ?string $notes = null, ?int $createdBy = null): EmployeeFixedSalaryDebtWaiver
    {
        if (! in_array($kind, [EmployeeFixedSalaryDebtWaiver::KIND_OPENING, EmployeeFixedSalaryDebtWaiver::KIND_CLOSING], true)) {
            throw ValidationException::withMessages([
                'kind' => 'نوع الترحيل غير صالح.',
            ]);
        }

        $summary = $this->getFixedSalaryMonthSummary($yearMonth);
        $rawKey = $kind === EmployeeFixedSalaryDebtWaiver::KIND_OPENING ? 'opening_debt_raw' : 'closing_debt_raw';
        $amount = (float) $summary[$rawKey];

        if ($amount <= 0.0001) {
            throw ValidationException::withMessages([
                'kind' => $kind === EmployeeFixedSalaryDebtWaiver::KIND_OPENING
                    ? 'لا يوجد مرحّل سابق لإزالته.'
                    : 'لا يوجد ترحيل لاحق لإزالته.',
            ]);
        }

        return $this->fixedSalaryDebtWaivers()->updateOrCreate(
            [
                'employee_id' => $this->id,
                'year_month' => $yearMonth,
                'kind' => $kind,
            ],
            [
                'amount' => $amount,
                'notes' => $notes,
                'created_by' => $createdBy,
            ]
        );
    }

    public function restoreFixedSalaryDebt(string $yearMonth, string $kind): bool
    {
        return (bool) $this->fixedSalaryDebtWaivers()
            ->where('year_month', $yearMonth)
            ->where('kind', $kind)
            ->delete();
    }

    private function fixedSalaryLedgerStartMonth(): Carbon
    {
        $candidates = [];

        if ($this->created_at) {
            $candidates[] = $this->created_at->copy()->startOfMonth();
        }

        $firstDiscountDate = $this->discounts()
            ->whereNotNull('discount_date')
            ->orderBy('discount_date')
            ->value('discount_date');
        if ($firstDiscountDate) {
            $candidates[] = Carbon::parse($firstDiscountDate)->startOfMonth();
        }

        $firstWithdrawalMonth = $this->salaryWithdrawals()
            ->orderBy('year_month')
            ->value('year_month');
        if ($firstWithdrawalMonth) {
            $candidates[] = Carbon::parse($firstWithdrawalMonth.'-01')->startOfMonth();
        }

        if ($candidates === []) {
            return Carbon::now()->startOfMonth();
        }

        return collect($candidates)->sortBy(fn (Carbon $d) => $d->timestamp)->first()->copy();
    }

    /**
     * سجل حضور شهري مع أيام الغياب (غياب = يوم عمل متوقع بدون أي سجل حضور/انصراف).
     *
     * @return array{
     *   absence_days_count: int,
     *   absence_dates: array<int, array{date: string, date_arabic: string, day_name: string, waived: bool}>,
     *   daily_log: array<int, array<string, mixed>>,
     *   allowed_vacation_days: int,
     *   excess_absence_days: int,
     *   daily_salary_rate: float,
     *   absence_deduction_amount: float
     * }
     */
    public function getMonthlyAttendanceSummary(string $yearMonth): array
    {
        [$year, $month] = array_map('intval', explode('-', $yearMonth));
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $todayAnchor = self::businessDayAnchorFromNow();

        $this->loadMissing('workSchedules');

        $waivedDates = $this->absenceDayWaivers()
            ->whereDate('waived_date', '>=', $start->toDateString())
            ->whereDate('waived_date', '<=', $end->toDateString())
            ->pluck('waived_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip();

        $rangeStart = $start->copy()->setTime(7, 0, 0);
        $rangeEnd = $end->copy()->addDay()->setTime(7, 0, 0);

        $attendances = $this->attendanceRecords()
            ->whereBetween('checkin_time', [$rangeStart, $rangeEnd])
            ->orderBy('checkin_time')
            ->get();

        $absenceDates = [];
        $dailyLog = [];
        $currentDate = $start->copy();

        while ($currentDate <= $end) {
            $dateString = $currentDate->toDateString();
            $isFuture = $dateString > $todayAnchor;
            $isToday = $dateString === $todayAnchor;
            $isOffDay = ! $this->isExpectedWorkingDay($currentDate);
            $isWaived = $waivedDates->has($dateString);

            [$dayStart, $dayEnd] = self::businessDayBoundsForAnchor($dateString);

            $dayAttendances = $attendances->filter(function ($attendance) use ($dayStart, $dayEnd) {
                $checkinTime = Carbon::parse($attendance->checkin_time);

                return $checkinTime >= $dayStart && $checkinTime < $dayEnd;
            });

            $records = $dayAttendances->map(function ($attendance) {
                $checkinTime = Carbon::parse($attendance->checkin_time);
                $checkoutTime = $attendance->checkout_time
                    ? Carbon::parse($attendance->checkout_time)
                    : null;

                return [
                    'checkin_time' => $checkinTime->format('H:i'),
                    'checkout_time' => $checkoutTime?->format('H:i'),
                    'late_minutes' => $attendance->late_minutes,
                    'total_hours' => $attendance->total_hours !== null ? (float) $attendance->total_hours : null,
                    'is_completed' => $attendance->checkout_time !== null,
                ];
            })->values()->all();

            $hasRecords = count($records) > 0;
            $rawAbsent = ! $isOffDay && ! $isFuture && ! $isToday && ! $hasRecords;
            $isAbsent = $rawAbsent && ! $isWaived;

            if ($rawAbsent) {
                $absenceDates[] = [
                    'date' => $dateString,
                    'date_arabic' => $currentDate->format('d/m/Y'),
                    'day_name' => $currentDate->locale('ar')->dayName,
                    'waived' => $isWaived,
                ];
            }

            $dailyLog[] = [
                'date' => $dateString,
                'date_arabic' => $currentDate->format('d/m/Y'),
                'day_name' => $currentDate->locale('ar')->dayName,
                'has_records' => $hasRecords,
                'is_absent' => $isAbsent,
                'is_absence_waived' => $rawAbsent && $isWaived,
                'is_off_day' => $isOffDay,
                'is_today' => $isToday,
                'is_future' => $isFuture,
                'records' => $records,
            ];

            $currentDate->addDay();
        }

        // أيام الغياب المحتسبة في الجزاء = غير المعفاة فقط
        $countedAbsenceDays = collect($absenceDates)->where('waived', false)->count();
        $allowedVacationDays = $this->isFixedSalary()
            ? max(0, (int) ($this->allowed_vacation_days ?? 0))
            : 0;
        $excessAbsenceDays = $this->isFixedSalary()
            ? max(0, $countedAbsenceDays - $allowedVacationDays)
            : 0;
        $dailySalaryRate = $this->isFixedSalary()
            ? round(((float) ($this->fixed_salary ?? 0)) / 30, 2)
            : 0.0;
        $absenceDeductionAmount = round($excessAbsenceDays * $dailySalaryRate, 2);

        return [
            'absence_days_count' => $countedAbsenceDays,
            'absence_dates' => $absenceDates,
            'daily_log' => $dailyLog,
            'allowed_vacation_days' => $allowedVacationDays,
            'excess_absence_days' => $excessAbsenceDays,
            'daily_salary_rate' => $dailySalaryRate,
            'absence_deduction_amount' => $absenceDeductionAmount,
        ];
    }

    public function waiveAbsenceDay(string $date, ?string $notes = null, ?int $createdBy = null): EmployeeAbsenceDayWaiver
    {
        $date = Carbon::parse($date)->toDateString();

        return EmployeeAbsenceDayWaiver::query()->updateOrCreate(
            [
                'employee_id' => $this->id,
                'waived_date' => $date,
            ],
            [
                'tenant_id' => $this->tenant_id,
                'notes' => $notes,
                'created_by' => $createdBy ?? auth()->id(),
            ]
        );
    }

    public function restoreAbsenceDayPenalty(string $date): void
    {
        $date = Carbon::parse($date)->toDateString();

        $this->absenceDayWaivers()
            ->whereDate('waived_date', $date)
            ->delete();
    }

    /**
     * هل اليوم ضمن أيام العمل المتوقعة للموظف؟
     * بدون جدول أسبوعي يُعتبر كل يوم يوم عمل.
     */
    public function isExpectedWorkingDay(Carbon $date): bool
    {
        if (! $this->usesWeeklySchedule()) {
            return true;
        }

        $this->loadMissing('workSchedules');
        $weekly = $this->workSchedules->firstWhere('day_of_week', (int) $date->dayOfWeek);

        return $weekly && $weekly->is_working;
    }

    /**
     * مزامنة خصم الغياب الزائد عن الإجازة المسموحة (راتب ثابت ÷ 30 × الأيام الزائدة).
     */
    public function syncAbsenceVacationDeduction(string $yearMonth): void
    {
        if (! $this->isFixedSalary()) {
            return;
        }

        [$year, $month] = array_map('intval', explode('-', $yearMonth));
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $discountDate = $end->toDateString();

        $attendance = $this->getMonthlyAttendanceSummary($yearMonth);
        $amount = (float) ($attendance['absence_deduction_amount'] ?? 0);
        $excess = (int) ($attendance['excess_absence_days'] ?? 0);
        $absence = (int) ($attendance['absence_days_count'] ?? 0);
        $allowed = (int) ($attendance['allowed_vacation_days'] ?? 0);
        $dailyRate = (float) ($attendance['daily_salary_rate'] ?? 0);

        $existing = $this->discounts()
            ->where('source', EmployeeDiscount::SOURCE_ABSENCE_VACATION)
            ->whereDate('discount_date', '>=', $start->toDateString())
            ->whereDate('discount_date', '<=', $end->toDateString())
            ->first();

        if ($amount <= 0) {
            if ($existing) {
                $existing->delete();
            }

            return;
        }

        $reason = sprintf(
            'خصم غياب زائد عن الإجازة: غياب %d يوم / مسموح %d — الزائد %d × %s جنيه',
            $absence,
            $allowed,
            $excess,
            number_format($dailyRate, 2)
        );

        if ($existing) {
            $existing->update([
                'amount' => $amount,
                'reason' => $reason,
                'discount_date' => $discountDate,
            ]);

            return;
        }

        EmployeeDiscount::create([
            'employee_id' => $this->id,
            'discount_date' => $discountDate,
            'amount' => $amount,
            'reason' => $reason,
            'source' => EmployeeDiscount::SOURCE_ABSENCE_VACATION,
            'created_by' => auth()->id(),
            'tenant_id' => $this->tenant_id,
        ]);
    }

    /**
     * الموظف الذي يعتمد عليه هذا الموظف في السماح بالحضور.
     */
    public function attendanceDependencyEmployee()
    {
        return $this->belongsTo(Employee::class, 'attendance_dependency_employee_id');
    }

    /**
     * الموظفون الذين يعتمدون على هذا الموظف.
     */
    public function dependents()
    {
        return $this->hasMany(Employee::class, 'attendance_dependency_employee_id');
    }

    public function attendanceGroup()
    {
        return $this->belongsTo(AttendanceGroup::class, 'attendance_group_id');
    }

    public function attendanceDeductionRules()
    {
        return $this->belongsToMany(AttendanceDeductionRule::class, 'deduction_rule_employee');
    }

    public function workSchedules()
    {
        return $this->hasMany(EmployeeWorkSchedule::class)->orderBy('day_of_week');
    }

    public function usesWeeklySchedule(): bool
    {
        return $this->relationLoaded('workSchedules')
            ? $this->workSchedules->isNotEmpty()
            : $this->workSchedules()->exists();
    }

    /**
     * @return array{is_working: bool, expected_checkin_time: string|null, expected_checkout_time: string|null, grace_minutes: int}
     */
    public function getEffectiveWorkScheduleForCheckin(Carbon $checkinTime): array
    {
        $dayOfWeek = $checkinTime->dayOfWeek;
        $weekly = $this->workSchedules->firstWhere('day_of_week', $dayOfWeek);

        if ($this->usesWeeklySchedule()) {
            if (! $weekly || ! $weekly->is_working) {
                return [
                    'is_working' => false,
                    'expected_checkin_time' => null,
                    'expected_checkout_time' => null,
                    'grace_minutes' => 0,
                ];
            }

            return [
                'is_working' => true,
                'expected_checkin_time' => $weekly->formattedExpectedCheckinTime()
                    ?? $this->formattedExpectedCheckinTime(),
                'expected_checkout_time' => $weekly->formattedExpectedCheckoutTime()
                    ?? $this->formattedExpectedCheckoutTime(),
                'grace_minutes' => $weekly->grace_minutes ?? (int) ($this->grace_minutes ?? 0),
            ];
        }

        return [
            'is_working' => (bool) $this->expected_checkin_time,
            'expected_checkin_time' => $this->formattedExpectedCheckinTime(),
            'expected_checkout_time' => $this->formattedExpectedCheckoutTime(),
            'grace_minutes' => (int) ($this->grace_minutes ?? 0),
        ];
    }

    /**
     * @return array<int, array{day_of_week: int, label: string, is_working: bool, expected_checkin_time: string, expected_checkout_time: string, grace_minutes: int|null}>
     */
    public function getWorkSchedulesForForm(): array
    {
        $existing = $this->workSchedules->keyBy('day_of_week');

        return collect(EmployeeWorkSchedule::DAY_LABELS)
            ->map(function (string $label, int $dayOfWeek) use ($existing) {
                $row = $existing->get($dayOfWeek);

                return [
                    'day_of_week' => $dayOfWeek,
                    'label' => $label,
                    'is_working' => $row ? (bool) $row->is_working : true,
                    'expected_checkin_time' => $row?->formattedExpectedCheckinTime() ?? '',
                    'expected_checkout_time' => $row?->formattedExpectedCheckoutTime() ?? '',
                    'grace_minutes' => $row?->grace_minutes,
                ];
            })
            ->values()
            ->all();
    }

    public function scheduleSummaryForDisplay(): ?string
    {
        if ($this->usesWeeklySchedule()) {
            $workingDays = $this->workSchedules->where('is_working', true);

            if ($workingDays->isEmpty()) {
                return 'بدون مواعيد';
            }

            $times = $workingDays
                ->map(fn (EmployeeWorkSchedule $row) => $row->formattedExpectedCheckinTime()
                    ?? $this->formattedExpectedCheckinTime())
                ->filter()
                ->unique()
                ->values();

            if ($times->count() === 1) {
                return $times->first();
            }

            return 'مواعيد مخصصة';
        }

        return $this->formattedExpectedCheckinTime();
    }

    public function formattedExpectedCheckinTime(): ?string
    {
        if (! $this->expected_checkin_time) {
            return null;
        }

        $parts = explode(':', (string) $this->expected_checkin_time);

        return sprintf('%02d:%02d', (int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0));
    }

    public function formattedExpectedCheckoutTime(): ?string
    {
        if (! $this->expected_checkout_time) {
            return null;
        }

        $parts = explode(':', (string) $this->expected_checkout_time);

        return sprintf('%02d:%02d', (int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0));
    }

    /**
     * إرجاع موظف يمنع تسجيل الحضور (سواء كان هو المعتمد عليه أو الموظف الحالي معتمد عليه).
     */
    public function getAttendanceBlockingEmployee(): ?Employee
    {
        $dependencyId = $this->attendance_dependency_employee_id;
        if ($dependencyId) {
            $dependencyEmployee = Employee::find($dependencyId);
            if ($dependencyEmployee && $dependencyEmployee->isCurrentlyPresent()) {
                return $dependencyEmployee;
            }
        }

        $dependentEmployee = Employee::where('attendance_dependency_employee_id', $this->id)
            ->get()
            ->first(fn (Employee $emp) => $emp->isCurrentlyPresent());
        if ($dependentEmployee) {
            return $dependentEmployee;
        }

        return null;
    }

    /**
     * عدد الحاضرين الآن داخل مجموعة الحضور لنفس الموظف.
     */
    public function getCurrentPresentCountInAttendanceGroup(): int
    {
        if ($this->attendance_group_id) {
            return Employee::where('attendance_group_id', $this->attendance_group_id)
                ->get()
                ->filter(fn (Employee $emp) => $emp->isCurrentlyPresent())
                ->count();
        }

        if (!$this->attendance_group_code) {
            return 0;
        }

        return Employee::where('attendance_group_code', $this->attendance_group_code)
            ->get()
            ->filter(fn (Employee $emp) => $emp->isCurrentlyPresent())
            ->count();
    }

    /**
     * رسالة منع الحضور بسبب حد أقصى لمجموعة حضور.
     */
    public function getAttendanceGroupCapacityBlockMessage(): ?string
    {
        if ($this->attendance_group_id && $this->attendanceGroup) {
            $presentCount = $this->getCurrentPresentCountInAttendanceGroup();
            if ($presentCount >= (int) $this->attendanceGroup->max_present) {
                return "لا يمكن تسجيل الحضور الآن. مجموعة ({$this->attendanceGroup->name}) وصلت للحد الأقصى ({$this->attendanceGroup->max_present}) حضور متزامن.";
            }

            return null;
        }

        if (!$this->attendance_group_code || !$this->attendance_group_max_present) {
            return null;
        }

        $presentCount = $this->getCurrentPresentCountInAttendanceGroup();
        if ($presentCount >= (int) $this->attendance_group_max_present) {
            return "لا يمكن تسجيل الحضور الآن. مجموعة ({$this->attendance_group_code}) وصلت للحد الأقصى ({$this->attendance_group_max_present}) حضور متزامن.";
        }

        return null;
    }

    /**
     * الحصول على سجل الحضور الحالي (إذا كان موجوداً)
     */
    public function getCurrentAttendance()
    {
        // البحث عن أي سجل حضور مفتوح (بدون وقت انصراف)
        return $this->attendanceRecords()
            ->whereNull('checkout_time')
            ->orderBy('checkin_time', 'desc')
            ->first();
    }

    /**
     * التحقق من وجود سجل حضور مفتوح
     */
    public function isCurrentlyPresent()
    {
        return $this->getCurrentAttendance() !== null;
    }

    /**
     * تاريخ بداية «يوم العمل» الحالي (من 7 ص إلى 7 ص): التقويم عند 7 ص يوم D يُعتبر يوم العمل D.
     */
    public static function businessDayAnchorFromNow(): string
    {
        return self::businessDayAnchorFromDateTime(Carbon::now());
    }

    /**
     * تاريخ ربط يوم العمل للحظة معيّنة (قبل 7 ص = يوم العمل السابق).
     */
    public static function businessDayAnchorFromDateTime(Carbon $dateTime): string
    {
        $local = $dateTime->copy()->timezone(config('app.timezone'));

        return $local->hour < 7
            ? $local->copy()->subDay()->toDateString()
            : $local->toDateString();
    }

    /**
     * فرق أيام العمل بين لحظتين (أو من لحظة إلى الآن) حسب حدود 7 ص → 7 ص.
     */
    public static function businessDayAgeInDays(Carbon $from, ?Carbon $to = null): int
    {
        $fromAnchor = self::businessDayAnchorFromDateTime($from);
        $toAnchor = self::businessDayAnchorFromDateTime($to ?? Carbon::now());

        return (int) Carbon::parse($fromAnchor)->diffInDays(Carbon::parse($toAnchor));
    }

    /**
     * حدود الفترة [بداية، نهاية) ليوم عمل مرتبط بتاريخ الربط (نفس يوم التقويم عند الساعة 7 ص).
     *
     * @return array{0: \Carbon\Carbon, 1: \Carbon\Carbon}
     */
    public static function businessDayBoundsForAnchor(string $anchorDate): array
    {
        $start = Carbon::parse($anchorDate)->setTime(7, 0, 0);
        $end = $start->copy()->addDay();

        return [$start, $end];
    }

    /**
     * نص توضيحي لفترة يوم العمل حسب تاريخ الربط
     */
    public static function periodTextForAnchorDate(string $anchorDate): string
    {
        $d = Carbon::parse($anchorDate)->format('Y-m-d');
        $next = Carbon::parse($anchorDate)->addDay()->format('Y-m-d');

        return "من الساعة 7:00 صباحاً {$d} إلى الساعة 7:00 صباحاً {$next}";
    }

    /**
     * إجمالي ساعات العمل ليوم عمل محدد (تاريخ الربط = نفس منطق الخصومات والراتب لليوم)
     */
    public function getHoursForBusinessDayAnchor(string $anchorDate): float
    {
        [$startDate, $endDate] = self::businessDayBoundsForAnchor($anchorDate);

        $attendances = $this->attendanceRecords()
            ->whereBetween('checkin_time', [$startDate, $endDate])
            ->get();

        $totalHours = 0;

        foreach ($attendances as $attendance) {
            $checkinTime = Carbon::parse($attendance->checkin_time);
            $checkoutTime = $attendance->checkout_time ?? Carbon::now();
            $checkoutTime = Carbon::parse($checkoutTime);

            if ($checkoutTime > $endDate) {
                $checkoutTime = $endDate;
            }

            $totalHours += $checkinTime->diffInHours($checkoutTime, true);
        }

        return (float) $totalHours;
    }

    /**
     * سجلات الحضور ليوم عمل محدد
     */
    public function getAttendanceRecordsForBusinessDayAnchor(string $anchorDate)
    {
        [$startDate, $endDate] = self::businessDayBoundsForAnchor($anchorDate);

        return $this->attendanceRecords()
            ->whereBetween('checkin_time', [$startDate, $endDate])
            ->orderBy('checkin_time', 'desc')
            ->get();
    }

    /**
     * خصومات يوم عمل محدد (حقل discount_date = تاريخ الربط)
     */
    public function getDiscountsForBusinessDayAnchor(string $anchorDate)
    {
        return $this->discounts()
            ->where('discount_date', Carbon::parse($anchorDate)->toDateString())
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function getDiscountTotalForBusinessDayAnchor(string $anchorDate): float
    {
        return (float) $this->getDiscountsForBusinessDayAnchor($anchorDate)->sum('amount');
    }

    /**
     * المبلغ بعد الخصومات ليوم عمل محدد
     */
    public function getAmountForBusinessDayAnchor(string $anchorDate): float
    {
        // الراتب الشهري الثابت لا يُحسب يومياً من الحضور
        if ($this->isFixedSalary()) {
            return 0;
        }

        $discountTotal = $this->getDiscountTotalForBusinessDayAnchor($anchorDate);

        if ($this->isDailySalary()) {
            $baseAmount = $this->hasAttendanceOnBusinessDay($anchorDate)
                ? (float) $this->daily_salary
                : 0;

            return round(max(0, $baseAmount - $discountTotal), 2);
        }

        $hours = $this->getHoursForBusinessDayAnchor($anchorDate);
        $baseAmount = $hours * (float) $this->hourly_rate;

        return $this->capHourlyPayout(max(0, $baseAmount - $discountTotal));
    }

    /**
     * سقف القبض ليوم عمل واحد. null = بدون سقف.
     */
    public function hourlyPayoutCapAmount(): ?float
    {
        if ($this->isFixedSalary() || $this->isDailySalary() || $this->hourly_payout_cap === null) {
            return null;
        }

        return round((float) $this->hourly_payout_cap, 2);
    }

    /**
     * يقص المبلغ المستحق ليوم العمل إذا تجاوز سقف القبض.
     */
    public function capHourlyPayout(float $amount): float
    {
        $cap = $this->hourlyPayoutCapAmount();
        if ($cap === null) {
            return round($amount, 2);
        }

        return round(min($amount, $cap), 2);
    }

    /**
     * الحصول على إجمالي ساعات العمل لليوم الحالي (من 7 صباحاً إلى 7 صباحاً للوم التالي)
     */
    public function getTodayHours()
    {
        return $this->getHoursForBusinessDayAnchor(self::businessDayAnchorFromNow());
    }

    /**
     * الحصول على سجلات الحضور لليوم الحالي (من 7 صباحاً إلى 7 صباحاً للوم التالي)
     */
    public function getTodayAttendanceRecords()
    {
        return $this->getAttendanceRecordsForBusinessDayAnchor(self::businessDayAnchorFromNow());
    }

    /**
     * الحصول على إجمالي المبلغ المستحق لليوم الحالي (من 7 صباحاً إلى 7 صباحاً للوم التالي)
     * مع خصم الخصومات اليومية
     */
    public function getTodayAmount()
    {
        return $this->getAmountForBusinessDayAnchor(self::businessDayAnchorFromNow());
    }

    /**
     * الحصول على خصومات اليوم الحالي
     */
    public function getTodayDiscounts()
    {
        return $this->getDiscountsForBusinessDayAnchor(self::businessDayAnchorFromNow());
    }

    /**
     * الحصول على إجمالي الخصومات لليوم الحالي
     */
    public function getTodayDiscountTotal()
    {
        $discounts = $this->getTodayDiscounts();
        return $discounts->sum('amount');
    }

    /**
     * خصومات يدوية لم تُربط بعد بيوم حضور (راتب الساعة فقط).
     */
    public function getPendingManualDiscounts()
    {
        return $this->discounts()
            ->whereNull('discount_date')
            ->where(function ($q) {
                $q->whereNull('source')
                    ->orWhere('source', EmployeeDiscount::SOURCE_MANUAL)
                    ->orWhere('source', EmployeeDiscount::SOURCE_FRIDGE_SHORTAGE);
            })
            ->orderBy('created_at')
            ->get();
    }

    /**
     * ربط الخصومات المعلّقة بيوم العمل عند أول حضور.
     */
    public function applyPendingManualDiscountsToBusinessDay(string $anchorDate, ?int $attendanceId = null): int
    {
        if ($this->isFixedSalary()) {
            return 0;
        }

        $pending = $this->getPendingManualDiscounts();
        $appliedDate = Carbon::parse($anchorDate)->toDateString();

        foreach ($pending as $discount) {
            $discount->update([
                'discount_date' => $appliedDate,
                'employee_attendance_id' => $attendanceId ?? $discount->employee_attendance_id,
            ]);
        }

        return $pending->count();
    }

    /**
     * الحصول على الفترة الزمنية الحالية للعرض
     */
    public function getCurrentPeriodText()
    {
        return self::periodTextForAnchorDate(self::businessDayAnchorFromNow());
    }

    /**
     * إجمالي ساعات العمل لفترة (كل يوم عمل 7 ص → 7 ص).
     */
    public function getHoursForPeriod($startDate, $endDate = null)
    {
        $endDate = $endDate ?? $startDate;
        $current = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();
        $total = 0.0;

        while ($current->lte($end)) {
            $total += $this->getHoursForBusinessDayAnchor($current->toDateString());
            $current->addDay();
        }

        return $total;
    }

    /**
     * إجمالي المبلغ المستحق لفترة (كل يوم عمل 7 ص → 7 ص، بعد الخصومات).
     */
    public function getAmountForPeriod($startDate, $endDate = null)
    {
        $endDate = $endDate ?? $startDate;
        $current = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();
        $total = 0.0;

        while ($current->lte($end)) {
            $total += $this->getAmountForBusinessDayAnchor($current->toDateString());
            $current->addDay();
        }

        return $total;
    }

    /**
     * الحصول على إجمالي المبلغ المستحق لفترة محددة (مع مراعاة الفترات الزمنية 7 صباحاً - 7 صباحاً)
     */
    public function getTotalAmountForPeriod($startDate, $endDate = null)
    {
        if ($endDate === null) {
            $endDate = $startDate;
        }

        // إذا كان نفس اليوم، نستخدم منطق الفترة الزمنية (7 صباحاً إلى 7 صباحاً للوم التالي)
        if ($startDate === $endDate) {
            $startDateTime = Carbon::parse($startDate)->setTime(7, 0, 0);
            $endDateTime = Carbon::parse($startDate)->addDay()->setTime(7, 0, 0);
        } else {
            // إذا كانت فترة، نستخدم من 7 صباحاً اليوم الأول إلى 7 صباحاً اليوم الأخير
            $startDateTime = Carbon::parse($startDate)->setTime(7, 0, 0);
            $endDateTime = Carbon::parse($endDate)->addDay()->setTime(7, 0, 0);
        }

        // البحث عن سجلات الحضور في الفترة المحددة
        $attendances = $this->attendanceRecords()
            ->whereBetween('checkin_time', [$startDateTime, $endDateTime])
            ->whereNotNull('checkout_time')
            ->get();

        $totalHours = 0;

        foreach ($attendances as $attendance) {
            $checkinTime = Carbon::parse($attendance->checkin_time);
            $checkoutTime = Carbon::parse($attendance->checkout_time);

            // التأكد من أن وقت الانصراف لا يتجاوز نهاية الفترة
            if ($checkoutTime > $endDateTime) {
                $checkoutTime = $endDateTime;
            }

            $totalHours += $checkinTime->diffInHours($checkoutTime, true);
        }

        if ($this->isDailySalary()) {
            return $this->getAmountForPeriod($startDate, $endDate);
        }

        return $totalHours * $this->hourly_rate;
    }

    /**
     * الحصول على سجل تسليم الراتب لتاريخ محدد
     */
    public function getSalaryDeliveryForDate($date)
    {
        return $this->salaryDeliveries()->where('salary_date', $date)->first();
    }

    /**
     * الحصول على حالة تسليم راتب اليوم
     */
    public function getTodayDeliveryStatus()
    {
        return $this->getSalaryDeliveryForDate(self::businessDayAnchorFromNow());
    }

    /**
     * إنشاء سجل تسليم راتب لتاريخ محدد
     */
    public function createSalaryDelivery($date, $hours, $amount)
    {
        return $this->salaryDeliveries()->create([
            'salary_date' => $date,
            'hours_worked' => $hours,
            'hourly_rate' => $this->recordedPayRate(),
            'total_amount' => $amount,
            'status' => 'pending'
        ]);
    }

    /**
     * إنشاء أو تحديث سجل تسليم راتب اليوم
     */
    public function createOrUpdateTodayDelivery()
    {
        $now = Carbon::now();
        $currentHour = $now->hour;
        
        // تحديد التاريخ الصحيح بناءً على الوقت الحالي
        if ($currentHour < 7) {
            $targetDate = $now->copy()->subDay()->toDateString();
        } else {
            $targetDate = $now->copy()->toDateString();
        }
        
        $hours = $this->getTodayHours();
        $amount = $this->getTodayAmount();
        
        // البحث عن سجل موجود
        $delivery = $this->getSalaryDeliveryForDate($targetDate);
        
        if ($delivery) {
            // تحديث السجل الموجود إذا لم يتم تسليمه بعد
            if (!$delivery->isDelivered()) {
                $delivery->update([
                    'hours_worked' => $hours,
                    'hourly_rate' => $this->recordedPayRate(),
                    'total_amount' => $amount
                ]);
            }
            return $delivery;
        } else {
            // إنشاء سجل جديد
            return $this->createSalaryDelivery($targetDate, $hours, $amount);
        }
    }

    /**
     * الحصول على إجمالي المبالغ المسلمة لفترة محددة
     */
    public function getDeliveredAmountForPeriod($startDate, $endDate = null)
    {
        if ($endDate === null) {
            $endDate = $startDate;
        }

        return $this->salaryDeliveries()
            ->where('status', 'delivered')
            ->whereBetween('salary_date', [$startDate, $endDate])
            ->sum('total_amount');
    }

    /**
     * إجمالي المبالغ التي سُلّمت فعلياً خلال يوم عمل (حسب delivered_at)، حتى لو كانت لأيام سابقة.
     */
    public function getAmountHandedOutDuringBusinessDay(string $anchorDate): float
    {
        return (float) $this->salaryDeliveries()
            ->deliveredDuringBusinessDay($anchorDate)
            ->sum('total_amount');
    }

    /**
     * إجمالي المبالغ التي سُلّمت فعلياً خلال فترة أيام عمل (حسب delivered_at).
     */
    public static function sumAmountHandedOutDuringBusinessDayRange(string $dateFrom, ?string $dateTo = null, ?callable $employeeConstraint = null): float
    {
        $query = SalaryDelivery::query()->where('status', 'delivered');

        if ($dateTo) {
            $query->deliveredDuringBusinessDayRange($dateFrom, $dateTo);
        } else {
            $query->deliveredDuringBusinessDay($dateFrom);
        }

        if ($employeeConstraint) {
            $query->whereHas('employee', $employeeConstraint);
        }

        return (float) $query->sum('total_amount');
    }

    /**
     * الحصول على إجمالي المبالغ غير المسلمة لفترة محددة
     */
    public function getPendingAmountForPeriod($startDate, $endDate = null)
    {
        if ($endDate === null) {
            $endDate = $startDate;
        }

        return $this->salaryDeliveries()
            ->where('status', 'pending')
            ->whereBetween('salary_date', [$startDate, $endDate])
            ->sum('total_amount');
    }
} 