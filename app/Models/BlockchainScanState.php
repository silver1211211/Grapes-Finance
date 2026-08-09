<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BlockchainScanState extends Model
{
    protected $fillable = [
        'chain',
        'last_processed_block',
        'last_processed_block_hash',
        'latest_known_block',
        'last_polled_at',
        'last_processed_at',
        'last_error',
    ];

    protected $casts = [
        'last_processed_block' => 'integer',
        'latest_known_block' => 'integer',
        'last_polled_at' => 'datetime',
        'last_processed_at' => 'datetime',
    ];
}
