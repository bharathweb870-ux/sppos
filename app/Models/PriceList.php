<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceList extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['name', 'description', 'is_default', 'is_active', 'effective_from', 'effective_to'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    public function isEffective(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $today = now()->toDateString();
        if ($this->effective_from !== null && $this->effective_from->toDateString() > $today) {
            return false;
        }
        if ($this->effective_to !== null && $this->effective_to->toDateString() < $today) {
            return false;
        }

        return true;
    }
}
