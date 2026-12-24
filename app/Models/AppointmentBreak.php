<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentBreak extends Model
{
    use BelongsToBusiness;

    protected $table = 'appointment_breaks';

    protected $fillable = ['appointment_staff_id', 'break_date', 'start_time', 'end_time', 'reason'];

    protected function casts(): array
    {
        return ['break_date' => 'date'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(AppointmentStaff::class, 'appointment_staff_id');
    }
}
