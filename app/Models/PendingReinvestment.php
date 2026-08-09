<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PendingReinvestment extends Model
{
    protected $fillable = [
        'user_id',
        'telegram_id',
        'amount',
        'plan_id',
        'expected_return',
        'duration_hours',
        'due_at',
        'token',
        'status',
        'confirmed_at',
        'expires_at',
    ];

    protected $casts = [
        'amount' => 'decimal:8',
        'expected_return' => 'decimal:8',
        'due_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return $this->status === 'pending' && !$this->isExpired();
    }
}
