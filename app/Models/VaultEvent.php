<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VaultEvent extends Model
{
    protected $guarded = [];
    protected $casts = ['amount_trx'=>'decimal:8','metadata'=>'array'];
}
