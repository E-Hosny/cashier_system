<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FridgeProductConfig extends Model
{
    use BelongsToTenant;

    public const MODE_NONE = 'none';

    public const MODE_ALL = 'all';

    public const MODE_CUSTOM = 'custom';

    protected $fillable = [
        'tenant_id',
        'product_id',
        'size',
        'deduct_on_pull',
        'deduct_on_sale',
        'is_active',
        'exclude_from_closing_count',
        'exclude_from_barcode_sale',
        'fifo_cashier_alert_enabled',
        'shelf_life_days',
        'stock_alert_qty',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'exclude_from_closing_count' => 'boolean',
            'exclude_from_barcode_sale' => 'boolean',
            'fifo_cashier_alert_enabled' => 'boolean',
            'shelf_life_days' => 'integer',
            'stock_alert_qty' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::bootBelongsToTenant();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function ingredientRules(): HasMany
    {
        return $this->hasMany(FridgeProductIngredientRule::class);
    }

    public function pendingLabels(): HasMany
    {
        return $this->hasMany(FridgePendingLabel::class);
    }
}
