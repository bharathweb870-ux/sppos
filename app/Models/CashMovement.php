<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class CashMovement extends Model
{
    use BelongsToBusiness;

    public const TYPE_SALE_PAYMENT = 'sale_payment';

    public const TYPE_REFUND = 'refund';

    public const TYPE_CASH_IN = 'cash_in';

    public const TYPE_CASH_OUT = 'cash_out';

    protected $fillable = [
        'branch_id', 'cash_register_session_id', 'user_id', 'type', 'amount',
        'reference_type', 'reference_id', 'note',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
