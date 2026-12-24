<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use BelongsToBusiness;

    public const CATEGORIES = ['count', 'weight', 'volume', 'length', 'area', 'time', 'packaging'];

    protected $fillable = [
        'business_id', 'name', 'abbreviation', 'category', 'is_base', 'conversion_factor',
        'allows_decimal', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_base' => 'boolean',
            'allows_decimal' => 'boolean',
            'is_active' => 'boolean',
            'conversion_factor' => 'decimal:6',
        ];
    }

    public function isGlobal(): bool
    {
        return $this->business_id === null;
    }
}
