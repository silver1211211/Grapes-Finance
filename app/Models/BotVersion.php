<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BotVersion extends Model
{
    protected $guarded = [];
    protected $hidden = ['bot_token', 'webhook_key'];
    protected $casts = [
        'bot_token' => 'encrypted',
        'is_current' => 'boolean',
        'activated_at' => 'datetime',
        'deactivated_at' => 'datetime',
    ];

    public static function current(): ?self
    {
        return static::where('is_current', true)->latest('version_number')->first();
    }
}
