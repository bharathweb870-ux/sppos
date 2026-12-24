<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderBillItem extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'order_bill_id', 'kitchen_order_item_id', 'product_name', 'quantity', 'unit_price',
        'modifiers', 'line_total',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_price' => 'decimal:2', 'modifiers' => 'array', 'line_total' => 'decimal:2'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(OrderBill::class, 'order_bill_id');
    }
}
