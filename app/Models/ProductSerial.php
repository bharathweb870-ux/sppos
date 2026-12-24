<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSerial extends Model
{
    use BelongsToBusiness;

    public const STATUS_IN_STOCK = 'in_stock';
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_SOLD = 'sold';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_UNDER_REPAIR = 'under_repair';
    public const STATUS_TRANSFERRED = 'transferred';

    public const STATUSES = [
        self::STATUS_IN_STOCK => 'In stock',
        self::STATUS_RESERVED => 'Reserved',
        self::STATUS_SOLD => 'Sold',
        self::STATUS_RETURNED => 'Returned',
        self::STATUS_UNDER_REPAIR => 'Under repair',
        self::STATUS_TRANSFERRED => 'Transferred',
    ];

    protected $fillable = [
        'product_id', 'variant_id', 'branch_id', 'supplier_id', 'purchase_order_id',
        'purchase_reference', 'serial_number', 'imei', 'status', 'sale_id', 'sold_at',
        'cost_price', 'selling_price', 'warranty_start', 'warranty_end', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'sold_at' => 'datetime',
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'warranty_start' => 'date',
            'warranty_end' => 'date',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
