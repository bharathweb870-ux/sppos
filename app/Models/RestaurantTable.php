<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestaurantTable extends Model
{
    use BelongsToBusiness;

    public const STATUS_AVAILABLE = 'free';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_CLEANING = 'cleaning';

    public const STATUS_OUT_OF_SERVICE = 'out_of_service';

    public const STATUSES = [
        'free' => 'Available',
        'occupied' => 'Occupied',
        'reserved' => 'Reserved',
        'cleaning' => 'Cleaning',
        'out_of_service' => 'Out of Service',
    ];

    protected $fillable = [
        'branch_id', 'restaurant_table_section_id', 'name', 'table_number', 'capacity',
        'description', 'status', 'is_active', 'reserved_at', 'reservation_note',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'reserved_at' => 'datetime', 'capacity' => 'integer'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(RestaurantTableSection::class, 'restaurant_table_section_id');
    }

    public function activeOrders(): HasMany
    {
        return $this->hasMany(KitchenOrder::class, 'restaurant_table_id')
            ->whereNotIn('status', ['completed', 'cancelled', 'merged'])
            ->whereNull('merged_into_order_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }
}
