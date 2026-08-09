<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoBlockchainTransfer extends Model
{
    protected $fillable = [
        'txid',
        'block_number',
        'block_timestamp',
        'amount',
        'from_address',
        'to_address',
        'consumed_for',
        'consumed_at',
    ];

    protected $casts = [
        'block_number' => 'integer',
        'block_timestamp' => 'datetime',
        'amount' => 'decimal:6',
        'consumed_at' => 'datetime',
    ];
}
