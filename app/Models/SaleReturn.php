<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleReturn extends Model
{
    use BelongsToBusiness;

    protected $table = 'returns';

    protected $fillable = [
        'branch_id', 'sale_id', 'customer_id', 'user_id', 'return_number', 'total',
        'reason', 'restocked', 'returned_at',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'restocked' => 'boolean',
            'returned_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_id');
    }
}
