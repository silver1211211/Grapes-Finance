<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Withdrawal extends Model
{
    protected $fillable = [
        'user_id',
        'telegram_id',
        'amount',
        'fee',
        'total_deducted',
        'currency',
        'wallet_address',
        'status',
        'reference',
        'metadata',
        'approved_by_telegram_id',
        'approved_at',
        'rejected_by_telegram_id',
        'rejected_at',
        'admin_message_id',
        'user_message_id',
        'notification_sent',
        'txid',
        'net_amount', 'payout_sun', 'blockchain_network', 'idempotency_key',
        'processing_at', 'broadcast_at', 'confirmed_at', 'last_blockchain_check_at',
        'failure_code', 'failure_description', 'retry_count', 'processing_source',
        'processing_admin_id', 'admin_chat_id', 'withdrawal_batch_id', 'confirmations',
    ];

    protected $casts = [
        'amount'            => 'decimal:8',
        'fee'               => 'decimal:8',
        'total_deducted'    => 'decimal:8',
        'metadata'          => 'array',
        'approved_at'       => 'datetime',
        'rejected_at'       => 'datetime',
        'notification_sent' => 'boolean',
        'net_amount' => 'decimal:8',
        'payout_sun' => 'integer',
        'processing_at' => 'datetime', 'broadcast_at' => 'datetime',
        'confirmed_at' => 'datetime', 'last_blockchain_check_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool   { return $this->status === 'pending'; }
    public function isApproved(): bool  { return $this->status === 'approved'; }
    public function isRejected(): bool  { return $this->status === 'rejected'; }
}
