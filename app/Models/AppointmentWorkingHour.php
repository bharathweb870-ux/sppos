<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentWorkingHour extends Model
{
    use BelongsToBusiness;

    protected $table = 'appointment_working_hours';

    protected $fillable = ['appointment_staff_id', 'branch_id', 'day_of_week', 'start_time', 'end_time'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(AppointmentStaff::class, 'appointment_staff_id');
    }
}
