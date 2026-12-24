<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'purchase_order_id', 'product_id', 'variant_id', 'product_name', 'sku', 'unit',
        'quantity', 'received_quantity', 'unit_cost', 'line_total', 'batch_number', 'expiry_date',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'unit_cost' => 'decimal:2',
            'line_total' => 'decimal:2',
            'expiry_date' => 'date',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function remainingQuantity(): string
    {
        return bcsub((string) $this->quantity, (string) $this->received_quantity, 3);
    }
}
