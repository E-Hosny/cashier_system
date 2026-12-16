<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeePosition extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
    ];

    protected static function booted(): void
    {
        static::bootBelongsToTenant();
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'position', 'name');
    }
}
