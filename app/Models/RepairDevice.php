<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RepairDevice extends Model
{
    use BelongsToBusiness;

    protected $table = 'repair_devices';

    protected $fillable = [
        'customer_id', 'device_type', 'brand', 'model', 'serial_imei',
        'condition', 'accessories', 'complaint', 'physical_notes',
        'received_at', 'expected_completion_at',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'expected_completion_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(RepairJob::class, 'repair_device_id');
    }
}
