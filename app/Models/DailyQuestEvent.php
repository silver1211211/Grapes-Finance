<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyQuestEvent extends Model
{
    protected $table = 'daily_quest_events';

    protected $fillable = [
        'user_id',
        'telegram_id',
        'quest_key',
        'event_reference',
        'quest_date',
        'amount',
        'metadata',
    ];

    protected $casts = [
        'quest_date' => 'date',
        'metadata'   => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
