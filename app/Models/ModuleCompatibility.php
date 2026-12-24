<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModuleCompatibility extends Model
{
    protected $fillable = ['module_key', 'business_type_id', 'is_compatible'];

    protected function casts(): array
    {
        return ['is_compatible' => 'boolean'];
    }
}
