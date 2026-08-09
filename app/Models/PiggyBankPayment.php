<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PiggyBankPayment extends Model
{
    protected $guarded = [];
    protected $casts = ['bonus_trx'=>'decimal:8','price_usd'=>'decimal:2','pay_amount'=>'decimal:18','cycle_started_at'=>'datetime','expires_at'=>'datetime','paid_at'=>'datetime','metadata'=>'array'];
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function piggyBank(): BelongsTo { return $this->belongsTo(PiggyBank::class); }
}
