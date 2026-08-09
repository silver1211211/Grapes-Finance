<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Investment extends Model
{
    protected $fillable = [
        'user_id',
        'telegram_id',
        'plan_id',
        'amount',
        'expected_return',
        'duration_hours',
        'due_at',
        'paid_at',
        'status',
        'unique_reference',
        'metadata',
        'notification_sent',
        'notification_sent_at',
    ];

    protected $casts = [
        'amount'               => 'decimal:8',
        'expected_return'      => 'decimal:8',
        'due_at'               => 'datetime',
        'paid_at'              => 'datetime',
        'metadata'             => 'array',
        'notification_sent'    => 'boolean',
        'notification_sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function isDue(): bool
    {
        return $this->status === 'pending' && $this->due_at->isPast();
    }
}
