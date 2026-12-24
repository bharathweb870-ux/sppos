<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseTransferItem extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'warehouse_transfer_id', 'product_id', 'product_name', 'sku', 'unit', 'quantity',
        'dispatched_quantity', 'received_quantity', 'discrepancy_quantity', 'discrepancy_note',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'dispatched_quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'discrepancy_quantity' => 'decimal:3',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(WarehouseTransfer::class, 'warehouse_transfer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
