<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppointmentService extends Model
{
    use BelongsToBusiness;

    protected $table = 'appointment_services';

    protected $fillable = ['name', 'category', 'description', 'duration_minutes', 'price', 'deposit_amount', 'tax_rate', 'is_active'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'deposit_amount' => 'decimal:2', 'tax_rate' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function staffAssignments(): HasMany
    {
        return $this->hasMany(AppointmentStaffService::class, 'appointment_service_id');
    }
}
