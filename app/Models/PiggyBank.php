<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PiggyBank extends Model
{
    protected $guarded = [];
    protected $casts = ['accumulated_trx' => 'decimal:8', 'cycle_started_at' => 'datetime'];
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
