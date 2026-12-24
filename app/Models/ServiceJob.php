<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceJob extends Model
{
    use BelongsToBusiness;

    protected $table = 'service_jobs';

    public const STATUS_NEW = 'new';
    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_ASSIGNED = 'assigned';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_ON_HOLD = 'on_hold';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_NEW, self::STATUS_PENDING, self::STATUS_CONFIRMED,
        self::STATUS_ASSIGNED, self::STATUS_IN_PROGRESS, self::STATUS_ON_HOLD,
        self::STATUS_COMPLETED, self::STATUS_CANCELLED,
    ];

    public const ALLOWED_TRANSITIONS = [
        self::STATUS_NEW => [self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_CANCELLED],
        self::STATUS_PENDING => [self::STATUS_CONFIRMED, self::STATUS_ASSIGNED, self::STATUS_CANCELLED],
        self::STATUS_CONFIRMED => [self::STATUS_ASSIGNED, self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
        self::STATUS_ASSIGNED => [self::STATUS_IN_PROGRESS, self::STATUS_ON_HOLD, self::STATUS_CANCELLED],
        self::STATUS_IN_PROGRESS => [self::STATUS_ON_HOLD, self::STATUS_COMPLETED, self::STATUS_CANCELLED],
        self::STATUS_ON_HOLD => [self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
        self::STATUS_COMPLETED => [],
        self::STATUS_CANCELLED => [],
    ];

    protected $fillable = [
        'branch_id', 'job_number', 'customer_id', 'service_id', 'job_type', 'description',
        'address', 'priority', 'scheduled_at', 'assigned_employee_id', 'estimated_cost',
        'labour_total', 'materials_total', 'additional_charges', 'discount_total',
        'tax_total', 'total', 'paid_total', 'due_total', 'status', 'notes',
        'completed_at', 'cancelled_at', 'cancellation_reason', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'estimated_cost' => 'decimal:2',
            'labour_total' => 'decimal:2',
            'materials_total' => 'decimal:2',
            'additional_charges' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'due_total' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ServiceCatalogue::class, 'service_id');
    }

    public function assignedEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_employee_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceJobItem::class, 'service_job_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ServiceJobStatusHistory::class, 'service_job_id')->orderBy('created_at');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ServiceJobPayment::class, 'service_job_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ServiceJobAttachment::class, 'service_job_id');
    }

    public function cleaningDetail(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ServiceJobCleaningDetail::class, 'service_job_id');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::ALLOWED_TRANSITIONS[$this->status] ?? [], true);
    }
}
