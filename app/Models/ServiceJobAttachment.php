<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceJobAttachment extends Model
{
    use BelongsToBusiness;

    protected $table = 'service_job_attachments';

    protected $fillable = ['service_job_id', 'path', 'type', 'uploaded_by'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }
}
