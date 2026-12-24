<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaiterAssignment extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['branch_id', 'kitchen_order_id', 'from_waiter_id', 'to_waiter_id', 'changed_by', 'reason'];

    public function fromWaiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_waiter_id');
    }

    public function toWaiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_waiter_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
