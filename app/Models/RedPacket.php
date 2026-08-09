<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RedPacket extends Model
{
    protected $fillable = [
        'batch_id',
        'from_name',
        'display_balance',
        'display_currency',
        'total_count',
        'remaining_count',
        'claim_url',
        'claim_token',
        'reward_trx',
        'remaining_amount_trx',
        'expires_at',
        'status',
        'created_by_user_id',
        'sender_telegram_id',
    ];

    protected $casts = [
        'display_balance'      => 'decimal:8',
        'reward_trx'           => 'decimal:8',
        'remaining_amount_trx' => 'decimal:8',
        'expires_at'           => 'datetime',
    ];

    public function claims(): HasMany
    {
        return $this->hasMany(RedPacketClaim::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(RedPacketBatch::class, 'batch_id');
    }

    public function isAvailable(): bool
    {
        return $this->status === 'active'
            && $this->remaining_count > 0
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function hoursLeft(): int
    {
        if (! $this->expires_at) {
            return 9999;
        }
        $diff = now()->diffInMinutes($this->expires_at, false);
        return $diff <= 0 ? 0 : (int) ceil($diff / 60);
    }

    public function displayId(): int
    {
        return 100000 + $this->id;
    }
}
