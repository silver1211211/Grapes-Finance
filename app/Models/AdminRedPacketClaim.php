<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminRedPacketClaim extends Model
{
    protected $fillable = [
        'admin_red_packet_task_id',
        'user_id',
        'telegram_id',
        'amount',
        'balance_before',
        'balance_after',
        'reference',
        'status',
        'metadata',
        'claimed_at',
    ];

    protected $casts = [
        'amount'         => 'decimal:8',
        'balance_before' => 'decimal:8',
        'balance_after'  => 'decimal:8',
        'metadata'       => 'array',
        'claimed_at'     => 'datetime',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(AdminRedPacketTask::class, 'admin_red_packet_task_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
