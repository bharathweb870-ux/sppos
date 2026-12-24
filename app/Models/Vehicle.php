<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'customer_id', 'registration_number', 'make', 'model', 'year',
        'vehicle_type', 'odometer', 'vin', 'notes',
    ];

    protected function casts(): array
    {
        return ['year' => 'integer', 'odometer' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(RepairJob::class, 'vehicle_id');
    }

    public function serviceHistory(): HasMany
    {
        return $this->hasMany(VehicleServiceHistory::class, 'vehicle_id');
    }
}
