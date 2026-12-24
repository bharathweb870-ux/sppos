<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalAsset extends Model
{
    use BelongsToBusiness;

    protected $table = 'rental_assets';

    protected $fillable = ['branch_id', 'category_id', 'asset_code', 'name', 'serial_number', 'description', 'hourly_rate', 'daily_rate', 'weekly_rate', 'monthly_rate', 'deposit_amount', 'status', 'notes'];

    protected function casts(): array
    {
        return ['hourly_rate' => 'decimal:2', 'daily_rate' => 'decimal:2', 'weekly_rate' => 'decimal:2', 'monthly_rate' => 'decimal:2', 'deposit_amount' => 'decimal:2'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(RentalAssetCategory::class, 'category_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(RentalBooking::class, 'rental_asset_id');
    }
}
