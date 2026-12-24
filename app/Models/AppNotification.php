<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class AppNotification extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'branch_id', 'user_id', 'dedupe_key', 'type', 'level', 'title',
        'message', 'action_url', 'data', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
        ];
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
