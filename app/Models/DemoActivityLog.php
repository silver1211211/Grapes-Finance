<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoActivityLog extends Model
{
    protected $fillable = [
        'type',
        'fake_grapes_id',
        'fake_referral_link',
        'amount',
        'usd_amount',
        'currency',
        'duration_text',
        'channel',
        'telegram_message_id',
        'status',
        'error_message',
        'sent_by',
        'blockchain_txid',
        'blockchain_from_address',
        'blockchain_to_address',
        'blockchain_transaction_at',
        'scheduled_post_at',
    ];

    protected $casts = [
        'amount'     => 'decimal:8',
        'usd_amount' => 'decimal:2',
        'blockchain_transaction_at' => 'datetime',
        'scheduled_post_at' => 'datetime',
    ];
}
