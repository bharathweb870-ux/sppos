<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductAttributeDefinition extends Model
{
    use BelongsToBusiness;

    public const INPUT_TYPES = ['text', 'number', 'select', 'multiselect', 'boolean'];

    protected $fillable = ['business_id', 'name', 'slug', 'input_type', 'options', 'description', 'is_active'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class, 'attribute_definition_id');
    }
}
