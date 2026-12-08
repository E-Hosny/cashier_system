<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferUnitPrice extends Model
{
    protected $fillable = [
        'offer_id',
        'product_id',
        'category_id',
        'size',
        'unit_price',
    ];

    protected $casts = [
        'unit_price' => 'float',
    ];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function toCashierArray(): array
    {
        return [
            'product_id' => $this->product_id !== null ? (int) $this->product_id : null,
            'category_id' => $this->category_id !== null ? (int) $this->category_id : null,
            'size' => $this->size ? (string) $this->size : null,
            'unit_price' => (float) $this->unit_price,
        ];
    }
}
