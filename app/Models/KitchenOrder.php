<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KitchenOrder extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'branch_id', 'order_number', 'restaurant_table_id', 'customer_id', 'sale_id', 'status', 'notes',
        'fired_at', 'completed_at', 'served_at', 'cancelled_at', 'cancellation_reason',
        'order_type', 'waiter_id', 'customer_name', 'customer_phone', 'delivery_address',
        'delivery_instructions', 'delivery_staff_id', 'delivery_fee', 'subtotal', 'discount_total',
        'service_charge_rate', 'service_charge_amount', 'tax_total', 'total', 'paid_total', 'due_total',
        'bill_status', 'bill_finalized_at', 'items', 'kot_printed_at', 'kot_sequence',
        'merged_into_order_id', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'fired_at' => 'datetime',
            'completed_at' => 'datetime',
            'served_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'bill_finalized_at' => 'datetime',
            'kot_printed_at' => 'datetime',
            'items' => 'array',
            'delivery_fee' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'service_charge_rate' => 'decimal:2',
            'service_charge_amount' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'due_total' => 'decimal:2',
            'kot_sequence' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'restaurant_table_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function waiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function deliveryStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_staff_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(KitchenOrderItem::class, 'kitchen_order_id')->orderBy('id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(KitchenTicket::class, 'kitchen_order_id')->orderBy('sequence');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(OrderBill::class, 'kitchen_order_id')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(RestaurantOrderEvent::class, 'kitchen_order_id')->orderBy('id');
    }

    public function waiterAssignments(): HasMany
    {
        return $this->hasMany(WaiterAssignment::class, 'kitchen_order_id')->orderBy('id');
    }

    public function isActive(): bool
    {
        return ! in_array($this->status, ['completed', 'cancelled', 'merged'], true)
            && $this->merged_into_order_id === null;
    }

    public function isBillLocked(): bool
    {
        return $this->sale_id !== null || in_array($this->bill_status, ['finalized', 'paid'], true);
    }

    public function orderTypeLabel(): string
    {
        return ucfirst(str_replace('_', ' ', $this->order_type ?: 'dine_in'));
    }
}
