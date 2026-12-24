<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleServiceHistory extends Model
{
    use BelongsToBusiness;

    protected $table = 'vehicle_service_history';

    protected $fillable = ['vehicle_id', 'repair_job_id', 'service_date', 'odometer', 'notes'];

    protected function casts(): array
    {
        return ['service_date' => 'date', 'odometer' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(RepairJob::class, 'repair_job_id');
    }
}
