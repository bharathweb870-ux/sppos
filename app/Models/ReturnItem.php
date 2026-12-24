<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class ReturnItem extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['return_id', 'sale_item_id', 'product_id', 'product_name', 'quantity', 'line_total'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'line_total' => 'decimal:2',
        ];
    }
}
