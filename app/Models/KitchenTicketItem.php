<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitchenTicketItem extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'kitchen_ticket_id', 'kitchen_order_item_id', 'product_name', 'quantity', 'unit',
        'modifiers', 'notes', 'status', 'ready_at',
    ];

    protected function casts(): array
    {
        return ['modifiers' => 'array', 'quantity' => 'decimal:3', 'ready_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class, 'kitchen_ticket_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(KitchenOrderItem::class, 'kitchen_order_item_id');
    }
}
