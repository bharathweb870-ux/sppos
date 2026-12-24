<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class ProductImportLog extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'user_id', 'filename', 'total_rows', 'imported_rows', 'updated_rows', 'error_rows', 'errors',
    ];

    protected function casts(): array
    {
        return ['errors' => 'array'];
    }
}
