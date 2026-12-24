<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    use BelongsToBusiness;

    public const INTERFACE_ADMIN = 'admin';

    public const INTERFACE_POS = 'pos';

    protected $fillable = ['name', 'slug', 'description', 'interface', 'is_system'];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    public function isPosInterface(): bool
    {
        return $this->interface === self::INTERFACE_POS;
    }
}
