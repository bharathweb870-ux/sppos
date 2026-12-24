<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceJobCleaningDetail extends Model
{
    use BelongsToBusiness;

    protected $table = 'service_job_cleaning_details';

    protected $fillable = [
        'service_job_id', 'job_type', 'site_name', 'site_address', 'property_type',
        'area_size', 'team_lead_employee_id', 'team_member_ids', 'recurring_rule',
        'recurring_until', 'checklist',
    ];

    protected function casts(): array
    {
        return [
            'area_size' => 'decimal:2',
            'team_member_ids' => 'array',
            'recurring_until' => 'date',
            'checklist' => 'array',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function teamLead(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'team_lead_employee_id');
    }
}
