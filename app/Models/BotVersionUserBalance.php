<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BotVersionUserBalance extends Model
{
    protected $guarded = [];
    protected $casts = [
        'legacy_available_balance' => 'decimal:8',
        'notice_shown_at' => 'datetime',
        'restored_at' => 'datetime',
    ];

    public function targetVersion() { return $this->belongsTo(BotVersion::class, 'target_bot_version_id'); }
}
