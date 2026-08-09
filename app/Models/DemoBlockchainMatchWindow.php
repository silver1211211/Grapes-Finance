<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoBlockchainMatchWindow extends Model
{
    protected $fillable = ['type', 'target_at', 'closes_at'];

    protected $casts = [
        'target_at' => 'datetime',
        'closes_at' => 'datetime',
    ];
}
