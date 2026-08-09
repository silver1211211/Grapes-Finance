<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VaultAccount extends Model
{
    protected $guarded = [];
    protected $casts = ['locked_trx'=>'decimal:8','ready_to_claim_trx'=>'decimal:8'];
}
