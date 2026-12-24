<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalAssetCategory extends Model
{
    use BelongsToBusiness;

    protected $table = 'rental_asset_categories';

    protected $fillable = ['name', 'description'];

    public function assets(): HasMany
    {
        return $this->hasMany(RentalAsset::class, 'category_id');
    }
}
