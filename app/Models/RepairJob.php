<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RepairJob extends Model
{
    use BelongsToBusiness;

    protected $table = 'repair_jobs';

    public const STATUS_RECEIVED = 'received';
    public const STATUS_INSPECTION = 'inspection';
    public const STATUS_DIAGNOSIS = 'diagnosis';
    public const STATUS_ESTIMATE = 'estimate';
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_QUALITY_CHECK = 'quality_check';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_NOTIFIED = 'notified';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_RECEIVED, self::STATUS_INSPECTION, self::STATUS_DIAGNOSIS,
        self::STATUS_ESTIMATE, self::STATUS_AWAITING_APPROVAL, self::STATUS_APPROVED,
        self::STATUS_IN_PROGRESS, self::STATUS_QUALITY_CHECK, self::STATUS_COMPLETED,
        self::STATUS_NOTIFIED, self::STATUS_DELIVERED, self::STATUS_CANCELLED,
    ];

    public const ALLOWED_TRANSITIONS = [
        self::STATUS_RECEIVED => [self::STATUS_INSPECTION, self::STATUS_CANCELLED],
        self::STATUS_INSPECTION => [self::STATUS_DIAGNOSIS, self::STATUS_CANCELLED],
        self::STATUS_DIAGNOSIS => [self::STATUS_ESTIMATE, self::STATUS_CANCELLED],
        self::STATUS_ESTIMATE => [self::STATUS_AWAITING_APPROVAL, self::STATUS_CANCELLED],
        self::STATUS_AWAITING_APPROVAL => [self::STATUS_APPROVED, self::STATUS_CANCELLED],
        self::STATUS_APPROVED => [self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
        self::STATUS_IN_PROGRESS => [self::STATUS_QUALITY_CHECK, self::STATUS_CANCELLED],
        self::STATUS_QUALITY_CHECK => [self::STATUS_COMPLETED, self::STATUS_IN_PROGRESS, self::STATUS_CANCELLED],
        self::STATUS_COMPLETED => [self::STATUS_NOTIFIED, self::STATUS_DELIVERED],
        self::STATUS_NOTIFIED => [self::STATUS_DELIVERED],
        self::STATUS_DELIVERED => [],
        self::STATUS_CANCELLED => [],
    ];

    protected $fillable = [
        'branch_id', 'job_number', 'repair_device_id', 'vehicle_id', 'customer_id',
        'assigned_employee_id', 'job_type', 'diagnosis', 'customer_complaint',
        'estimate_status', 'labour_total', 'parts_total', 'additional_charges',
        'discount_total', 'tax_total', 'total', 'paid_total', 'due_total', 'status',
        'warranty_months', 'warranty_start', 'warranty_end', 'completed_at',
        'delivered_at', 'cancelled_at', 'cancellation_reason', 'notes',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'warranty_start' => 'date',
            'warranty_end' => 'date',
            'completed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'labour_total' => 'decimal:2',
            'parts_total' => 'decimal:2',
            'additional_charges' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'due_total' => 'decimal:2',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(RepairDevice::class, 'repair_device_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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
        return $this->hasMany(RepairJobItem::class, 'repair_job_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(RepairJobStatusHistory::class, 'repair_job_id')->orderBy('created_at');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(RepairPayment::class, 'repair_job_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RepairAttachment::class, 'repair_job_id');
    }

    public function warrantyClaims(): HasMany
    {
        return $this->hasMany(RepairWarrantyClaim::class, 'repair_job_id');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::ALLOWED_TRANSITIONS[$this->status] ?? [], true);
    }
}
