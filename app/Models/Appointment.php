<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appointment extends Model
{
    use BelongsToBusiness;

    protected $table = 'appointments';

    public const STATUS_BOOKED = 'booked';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CHECKED_IN = 'checked_in';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_NO_SHOW = 'no_show';
    public const STATUS_RESCHEDULED = 'rescheduled';

    public const STATUSES = [
        self::STATUS_BOOKED, self::STATUS_CONFIRMED, self::STATUS_CHECKED_IN,
        self::STATUS_COMPLETED, self::STATUS_CANCELLED, self::STATUS_NO_SHOW,
        self::STATUS_RESCHEDULED,
    ];

    protected $fillable = [
        'branch_id', 'customer_id', 'appointment_staff_id', 'appointment_service_id',
        'start_at', 'end_at', 'duration_minutes', 'status', 'price', 'deposit_amount',
        'paid_amount', 'notes', 'created_by', 'cancelled_at', 'no_show_at', 'rescheduled_from',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'no_show_at' => 'datetime',
            'price' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(AppointmentStaff::class, 'appointment_staff_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(AppointmentService::class, 'appointment_service_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(AppointmentReminder::class, 'appointment_id');
    }
}
