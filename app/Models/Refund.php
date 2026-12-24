<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['return_id', 'sale_id', 'user_id', 'refund_number', 'method', 'amount', 'refunded_at'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'refunded_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Sale::class);
    }

    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(\App\Models\SaleReturn::class, 'return_id');
    }
}
