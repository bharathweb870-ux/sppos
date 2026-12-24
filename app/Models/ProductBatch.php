<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBatch extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'product_id', 'branch_id', 'warehouse_id', 'batch_number', 'manufacturing_date',
        'expiry_date', 'quantity', 'received_quantity', 'cost_price', 'purchase_order_id',
        'purchase_reference', 'supplier_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'manufacturing_date' => 'date',
            'expiry_date' => 'date',
            'quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'cost_price' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->isPast() && ! $this->expiry_date->isToday();
    }

    public function isNearExpiry(int $days = 30): bool
    {
        if ($this->expiry_date === null || $this->isExpired()) {
            return false;
        }

        return $this->expiry_date->lte(now()->addDays($days));
    }

    public function statusLabel(): string
    {
        if ($this->isExpired()) {
            return 'expired';
        }
        if ($this->isNearExpiry()) {
            return 'near_expiry';
        }

        return 'ok';
    }
}
