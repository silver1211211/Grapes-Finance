<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminTrustedDevice extends Model
{
    protected $fillable = [
        'admin_id',
        'token_hash',
        'ip_address',
        'user_agent',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }
}
