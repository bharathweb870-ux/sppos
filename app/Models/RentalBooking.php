<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RentalBooking extends Model
{
    use BelongsToBusiness;

    protected $table = 'rental_bookings';

    public const STATUS_RESERVED = 'reserved';
    public const STATUS_CHECKED_OUT = 'checked_out';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'branch_id', 'customer_id', 'rental_asset_id', 'start_at', 'end_at',
        'rate_type', 'rate', 'quantity', 'rental_total', 'deposit_amount', 'paid_amount',
        'status', 'notes', 'created_by', 'checked_out_at', 'returned_at',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'returned_at' => 'datetime',
            'rate' => 'decimal:2',
            'rental_total' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(RentalAsset::class, 'rental_asset_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(RentalReturn::class, 'rental_booking_id');
    }

    public function agreement(): HasOne
    {
        return $this->hasOne(RentalAgreement::class, 'rental_booking_id');
    }
}
