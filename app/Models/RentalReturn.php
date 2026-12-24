<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalReturn extends Model
{
    use BelongsToBusiness;

    protected $table = 'rental_returns';

    protected $fillable = ['rental_booking_id', 'returned_at', 'condition_in', 'damage_charges', 'late_fee', 'deposit_refund', 'final_total', 'notes', 'processed_by'];

    protected function casts(): array
    {
        return [
            'returned_at' => 'datetime',
            'damage_charges' => 'decimal:2',
            'late_fee' => 'decimal:2',
            'deposit_refund' => 'decimal:2',
            'final_total' => 'decimal:2',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RentalBooking::class, 'rental_booking_id');
    }
}
