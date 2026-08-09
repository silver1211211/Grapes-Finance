<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Deposit extends Model
{
    protected $fillable = [
        'user_id',
        'telegram_id',
        'amount',
        'usd_amount',
        'currency',
        'pay_currency',
        'duration_text',
        'status',
        'reference',
        'oxapay_track_id',
        'oxapay_address',
        'oxapay_qr_code',
        'oxapay_raw_response',
        'blockchain_txid',
        'payment_provider',
        'credited',
        'notification_sent',
        'notification_sent_at',
        'referral_commission_processed',
        'referral_commission_processed_at',
        'metadata',
    ];

    protected $casts = [
        'amount'                           => 'decimal:8',
        'usd_amount'                       => 'decimal:2',
        'credited'                         => 'boolean',
        'notification_sent'                => 'boolean',
        'notification_sent_at'             => 'datetime',
        'referral_commission_processed'    => 'boolean',
        'referral_commission_processed_at' => 'datetime',
        'oxapay_raw_response'              => 'array',
        'metadata'                         => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool { return $this->status === 'pending'; }
    public function isSuccess(): bool { return $this->status === 'success'; }
}
