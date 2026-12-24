<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItemModifier extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'sale_item_id', 'modifier_option_id', 'group_name', 'option_name', 'price_adjustment', 'quantity',
    ];

    protected function casts(): array
    {
        return ['price_adjustment' => 'decimal:2', 'quantity' => 'integer'];
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }
}
