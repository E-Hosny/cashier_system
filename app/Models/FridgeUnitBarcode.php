<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FridgeUnitBarcode extends Model
{
    use BelongsToTenant;

    public const STATUS_IN_STOCK = 'in_stock';

    public const STATUS_SOLD = 'sold';

    public const STATUS_VOID = 'void';

    public const STATUS_WASTED = 'wasted';

    /** عجز تقفيلة — ليس هالك */
    public const STATUS_SHORTAGE = 'shortage';

    protected $fillable = [
        'tenant_id',
        'fridge_pending_label_id',
        'fridge_product_config_id',
        'product_id',
        'size',
        'ingredient_mode',
        'unit_code',
        'short_code',
        'coded_at',
        'printed_at',
        'status',
        'branch_id',
        'order_id',
        'order_item_id',
        'sold_at',
        'wasted_at',
        'wasted_by',
        'waste_note',
        'shortage_at',
        'shortage_by',
        'shortage_note',
        'shortage_submission_id',
    ];

    protected function casts(): array
    {
        return [
            'coded_at' => 'datetime',
            'printed_at' => 'datetime',
            'sold_at' => 'datetime',
            'wasted_at' => 'datetime',
            'shortage_at' => 'datetime',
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

    public function config(): BelongsTo
    {
        return $this->belongsTo(FridgeProductConfig::class, 'fridge_product_config_id');
    }

    public function pendingLabel(): BelongsTo
    {
        return $this->belongsTo(FridgePendingLabel::class, 'fridge_pending_label_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function wastedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wasted_by');
    }

    public function isInStock(): bool
    {
        return $this->status === self::STATUS_IN_STOCK;
    }
}
