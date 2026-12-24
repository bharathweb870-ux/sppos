<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class SalePayment extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['sale_id', 'order_bill_id', 'method', 'amount', 'reference', 'paid_at'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }
}
