<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosTemplate extends Model
{
    protected $fillable = [
        'key', 'name', 'description', 'layout_key', 'default_modules', 'default_attributes',
        'default_units', 'receipt_format', 'inventory_mode', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_modules' => 'array',
            'default_attributes' => 'array',
            'default_units' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function businessTypes(): HasMany
    {
        return $this->hasMany(BusinessType::class);
    }
}
