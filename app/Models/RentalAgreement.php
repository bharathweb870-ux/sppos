<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalAgreement extends Model
{
    use BelongsToBusiness;

    protected $table = 'rental_agreements';

    protected $fillable = ['rental_booking_id', 'terms', 'signed_at', 'signed_by'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RentalBooking::class, 'rental_booking_id');
    }
}
