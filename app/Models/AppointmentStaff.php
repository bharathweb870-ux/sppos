<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppointmentStaff extends Model
{
    use BelongsToBusiness;

    protected $table = 'appointment_staff';

    protected $fillable = ['user_id', 'branch_id', 'display_name', 'color', 'skills', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(AppointmentStaffService::class, 'appointment_staff_id');
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(AppointmentWorkingHour::class, 'appointment_staff_id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'appointment_staff_id');
    }

    public function getNameAttribute(): string
    {
        return $this->display_name ?: (string) ($this->user?->name ?? '');
    }
}
