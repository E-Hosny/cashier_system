<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    use BelongsToTenant;

    public const KIND_BUNDLE = 'bundle';

    public const KIND_UNIT_PRICE = 'unit_price';

    public const RULE_FIXED_PRODUCTS = 'fixed_products';

    public const RULE_CATEGORY_PICK = 'category_pick';

    public const RULE_PRODUCT_PICK = 'product_pick';

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'kind',
        'offer_price',
        'min_quantity',
        'category_id',
        'is_active',
        'priority',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'offer_price' => 'float',
        'min_quantity' => 'integer',
        'is_active' => 'boolean',
        'priority' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function rules(): HasMany
    {
        return $this->hasMany(OfferRule::class)->orderBy('slot_index');
    }

    public function unitPrices(): HasMany
    {
        return $this->hasMany(OfferUnitPrice::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function isUnitPrice(): bool
    {
        return ($this->kind ?? self::KIND_BUNDLE) === self::KIND_UNIT_PRICE;
    }

    public function scopeActive($query)
    {
        $now = Carbon::now();

        return $query
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            });
    }

    public function toCashierArray(): array
    {
        $this->loadMissing(['rules.products.product:id,name,category_id', 'unitPrices']);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'kind' => $this->kind ?: self::KIND_BUNDLE,
            'offer_price' => $this->offer_price !== null ? (float) $this->offer_price : null,
            'min_quantity' => $this->min_quantity !== null ? (int) $this->min_quantity : null,
            'category_id' => $this->category_id !== null ? (int) $this->category_id : null,
            'priority' => (int) $this->priority,
            'rules' => $this->rules->map(fn (OfferRule $rule) => $rule->toCashierArray())->values()->all(),
            'unit_prices' => $this->unitPrices->map(fn (OfferUnitPrice $row) => $row->toCashierArray())->values()->all(),
        ];
    }
}
