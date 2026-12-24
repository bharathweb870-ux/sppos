<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceCatalogue extends Model
{
    use BelongsToBusiness;

    protected $table = 'service_catalogue';

    protected $fillable = [
        'code', 'name', 'category', 'description', 'duration_minutes',
        'base_price', 'tax_rate', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'base_price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(ServiceJob::class, 'service_id');
    }
}
