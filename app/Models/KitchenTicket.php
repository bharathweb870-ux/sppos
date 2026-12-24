<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KitchenTicket extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'branch_id', 'kitchen_order_id', 'ticket_number', 'sequence', 'order_number', 'order_type',
        'table_name', 'waiter_name', 'status', 'notes', 'created_by', 'accepted_by', 'accepted_at',
        'preparing_by', 'preparing_at', 'ready_by', 'ready_at', 'served_by', 'served_at',
        'cancelled_by', 'cancelled_at', 'cancel_reason', 'print_count', 'printed_at',
    ];

    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
            'preparing_at' => 'datetime',
            'ready_at' => 'datetime',
            'served_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'printed_at' => 'datetime',
            'print_count' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(KitchenOrder::class, 'kitchen_order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(KitchenTicketItem::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function preparingBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'preparing_by');
    }

    public function readyBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ready_by');
    }

    public function servedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'served_by');
    }
}
