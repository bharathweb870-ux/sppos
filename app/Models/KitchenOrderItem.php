<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitchenOrderItem extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'branch_id', 'kitchen_order_id', 'product_id', 'product_name', 'sku', 'unit', 'quantity',
        'unit_price', 'tax_rate', 'discount_amount', 'modifiers', 'notes', 'kitchen_status',
        'kot_ticket_id', 'is_served', 'served_at', 'added_by', 'guest_number',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'modifiers' => 'array',
            'is_served' => 'boolean',
            'served_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(KitchenOrder::class, 'kitchen_order_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class, 'kot_ticket_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function modifierTotal(): string
    {
        $total = '0.00';
        foreach ((array) $this->modifiers as $modifier) {
            $total = bcadd($total, (string) ($modifier['price_adjustment'] ?? '0'), 2);
        }

        return $total;
    }

    public function lineSubtotal(): string
    {
        $unit = bcadd((string) $this->unit_price, $this->modifierTotal(), 2);
        $gross = bcmul($unit, (string) $this->quantity, 2);

        return bcsub($gross, (string) $this->discount_amount, 2);
    }

    public function taxAmount(): string
    {
        $subtotal = $this->lineSubtotal();
        $rate = (string) $this->tax_rate;
        if (bccomp($rate, '0', 2) <= 0) {
            return '0.00';
        }

        $raw = bcdiv(bcmul($subtotal, $rate, 6), '100', 6);

        return bccomp($raw, '0', 6) >= 0 ? bcadd($raw, '0.005', 2) : bcsub($raw, '0.005', 2);
    }

    public function lineTotal(): string
    {
        return bcadd($this->lineSubtotal(), $this->taxAmount(), 2);
    }
}
