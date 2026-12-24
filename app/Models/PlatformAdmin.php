<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class PlatformAdmin extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_SUPPORT_ADMIN = 'support_admin';

    public const ROLE_FINANCE_ADMIN = 'finance_admin';

    public const ROLES = [
        self::ROLE_SUPER_ADMIN => 'Super Admin',
        self::ROLE_SUPPORT_ADMIN => 'Support Admin',
        self::ROLE_FINANCE_ADMIN => 'Finance Admin',
    ];

    protected $fillable = ['name', 'email', 'password', 'role'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => self::ROLE_SUPPORT_ADMIN,
        'is_active' => true,
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_code_hash'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function canViewFinancials(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_FINANCE_ADMIN], true);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }
}
