<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RedPacketActivityLog extends Model
{
    protected $fillable = [
        'type',
        'user_id',
        'telegram_id',
        'related_id',
        'amount',
        'reference',
        'metadata',
    ];

    protected $casts = [
        'amount'   => 'decimal:8',
        'metadata' => 'array',
    ];
}
