<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FridgeStockAlertState extends Model
{
    protected $fillable = [
        'tenant_id',
        'branch_id',
        'fridge_product_config_id',
        'alerted',
    ];

    protected function casts(): array
    {
        return [
            'alerted' => 'boolean',
        ];
    }
}
