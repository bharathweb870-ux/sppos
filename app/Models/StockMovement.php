<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use BelongsToBusiness;

    public const TYPE_LABELS = [
        'adjustment' => 'Manual adjustment',
        'opening_stock' => 'Opening stock',
        'damaged' => 'Damaged stock',
        'sale' => 'Sale',
        'sale_return' => 'Sale return',
        'purchase' => 'Purchase received',
        'transfer_out' => 'Transfer out',
        'transfer_in' => 'Transfer in',
        'warehouse_transfer_out' => 'Warehouse transfer dispatch',
        'warehouse_transfer_in' => 'Warehouse transfer receipt',
        'recipe_consumption' => 'Recipe ingredient consumption',
        'reservation' => 'Stock reservation',
        'release' => 'Stock reservation release',
        'variant_merge' => 'Variant merge',
    ];

    protected $fillable = [
        'branch_id', 'warehouse_id', 'warehouse_location_id', 'product_id', 'product_variant_id',
        'user_id', 'type', 'quantity_change', 'balance_after', 'reference_type', 'reference_id',
        'product_batch_id', 'product_serial_id', 'reason',
    ];

    protected function casts(): array
    {
        return [
            'quantity_change' => 'decimal:3',
            'balance_after' => 'decimal:3',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
