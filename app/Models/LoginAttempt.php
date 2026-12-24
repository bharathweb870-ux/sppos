<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginAttempt extends Model
{
    protected $fillable = ['email', 'user_id', 'ip_address', 'user_agent', 'successful'];

    protected function casts(): array
    {
        return ['successful' => 'boolean'];
    }
}
