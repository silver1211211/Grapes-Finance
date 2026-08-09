<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyQuestProgress extends Model
{
    protected $table = 'daily_quest_progress';

    protected $fillable = [
        'user_id',
        'telegram_id',
        'quest_type',
        'quest_date',
        'progress',
        'target',
        'claimed',
        'claimed_at',
        'reward_amount',
        'metadata',
    ];

    protected $casts = [
        'quest_date'    => 'date',
        'claimed'       => 'boolean',
        'claimed_at'    => 'datetime',
        'reward_amount' => 'float',
        'metadata'      => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isCompleted(): bool
    {
        return $this->progress >= $this->target;
    }
}
