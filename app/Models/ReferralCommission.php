<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralCommission extends Model
{
    protected $fillable = [
        'deposit_id',
        'transaction_id',
        'referred_user_id',
        'referrer_id',
        'level',
        'deposit_amount',
        'commission_percent',
        'commission_amount',
        'status',
        'reference',
        'metadata',
    ];

    protected $casts = [
        'deposit_amount' => 'decimal:8',
        'commission_percent' => 'decimal:2',
        'commission_amount' => 'decimal:8',
        'metadata' => 'array',
    ];

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }
}
