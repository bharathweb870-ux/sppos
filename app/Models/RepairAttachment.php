<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RepairAttachment extends Model
{
    use BelongsToBusiness;

    protected $table = 'repair_attachments';

    protected $fillable = ['repair_job_id', 'path', 'type', 'uploaded_by'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(RepairJob::class, 'repair_job_id');
    }
}
