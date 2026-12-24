<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RepairWarrantyClaim extends Model
{
    use BelongsToBusiness;

    protected $table = 'repair_warranty_claims';

    protected $fillable = ['repair_job_id', 'claim_date', 'description', 'status', 'handled_by'];

    protected function casts(): array
    {
        return ['claim_date' => 'date'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(RepairJob::class, 'repair_job_id');
    }
}
