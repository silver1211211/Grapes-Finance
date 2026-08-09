<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RedPacketClaim extends Model
{
    protected $fillable = [
        'red_packet_id',
        'user_id',
        'telegram_id',
        'status',
        'reward_trx',
        'credited_at',
    ];

    protected $casts = [
        'reward_trx'  => 'decimal:8',
        'credited_at' => 'datetime',
    ];

    public function redPacket(): BelongsTo
    {
        return $this->belongsTo(RedPacket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
