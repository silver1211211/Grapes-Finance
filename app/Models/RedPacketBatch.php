<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RedPacketBatch extends Model
{
    protected $fillable = [
        'sender_user_id',
        'sender_telegram_id',
        'total_amount',
        'packet_count',
        'claimed_count',
        'status',
        'reference',
    ];

    protected $casts = [
        'total_amount' => 'decimal:8',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function packets(): HasMany
    {
        return $this->hasMany(RedPacket::class, 'batch_id');
    }
}
