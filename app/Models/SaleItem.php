<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'sale_id', 'product_id', 'variant_id', 'product_name', 'sku', 'unit', 'unit_price', 'quantity',
        'line_subtotal', 'discount_amount', 'tax_rate', 'tax_amount', 'line_total', 'serial_ids', 'modifiers', 'notes', 'guest_number',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'quantity' => 'decimal:3',
            'line_subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'serial_ids' => 'array',
            'modifiers' => 'array',
        ];
    }

    public function sale(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function variant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function batchAllocations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SaleItemBatchAllocation::class, 'sale_item_id');
    }

    public function modifierRows(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SaleItemModifier::class, 'sale_item_id');
    }
}
