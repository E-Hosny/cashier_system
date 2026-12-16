<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClosingPhotoReportSubmission extends Model
{
    use BelongsToBranch;
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'closing_type',
        'business_date',
        'submitted_by',
        'completed_at',
        'fridge_counted_at',
        'fridge_shortage_employee_id',
        'fridge_shortage_discount_id',
        'fridge_shortage_amount',
        'shortages_completed_at',
    ];

    protected $casts = [
        'business_date' => 'date',
        'completed_at' => 'datetime',
        'fridge_counted_at' => 'datetime',
        'fridge_shortage_amount' => 'decimal:2',
        'shortages_completed_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::bootBelongsToTenant();
        static::bootBelongsToBranch();
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function photos()
    {
        return $this->hasMany(ClosingPhotoReportPhoto::class, 'submission_id');
    }

    public function fridgeCounts()
    {
        return $this->hasMany(ClosingPhotoReportFridgeCount::class, 'submission_id');
    }

    public function fridgeShortageEmployee()
    {
        return $this->belongsTo(Employee::class, 'fridge_shortage_employee_id');
    }

    public function fridgeShortageDiscount()
    {
        return $this->belongsTo(EmployeeDiscount::class, 'fridge_shortage_discount_id');
    }

    public function shortageAnswers()
    {
        return $this->hasMany(ClosingPhotoReportShortageAnswer::class, 'submission_id');
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }

    public function isFridgeCounted(): bool
    {
        return $this->fridge_counted_at !== null;
    }

    public function isShortagesCompleted(): bool
    {
        return $this->shortages_completed_at !== null;
    }
}
