<?php

use App\Models\DemoBlockchainTransfer;
use App\Services\DemoTronTransferService;
use App\Services\TronBlockScanner;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

DB::beginTransaction();
try {
    $suffix = bin2hex(random_bytes(24));
    DemoBlockchainTransfer::create([
        'txid' => str_pad('01'.$suffix, 64, '0'),
        'block_number' => 1,
        'block_timestamp' => now()->subSeconds(9),
        'amount' => 555555.123456,
        'from_address' => 'TZGi2ja2jK6yyE1CbbrrLbokwf47h2wZrz',
        'to_address' => 'TB37WWozkkenGVYWD7Do2N5WT2CedqDktJ',
    ]);
    $fresh = DemoBlockchainTransfer::create([
        'txid' => str_pad('02'.$suffix, 64, '0'),
        'block_number' => 2,
        'block_timestamp' => now()->subSecond(),
        'amount' => 555555.654321,
        'from_address' => 'TZGi2ja2jK6yyE1CbbrrLbokwf47h2wZrz',
        'to_address' => 'TB37WWozkkenGVYWD7Do2N5WT2CedqDktJ',
    ]);

    $target = now();
    $claimed = $app->make(DemoTronTransferService::class)->claim('deposit', 555555, 555556, $target, $target->copy()->addSeconds(10));
    $blockTimeMs = now()->startOfSecond()->getTimestampMs();
    $extracted = $app->make(TronBlockScanner::class)->extractNativeTrxTransfers([
        'block_header' => ['raw_data' => ['timestamp' => $blockTimeMs]],
        'transactions' => [[
            'txID' => str_repeat('a', 64),
            'ret' => [['contractRet' => 'SUCCESS']],
            'raw_data' => [
                'timestamp' => $blockTimeMs + 120000,
                'contract' => [[
                    'type' => 'TransferContract',
                    'parameter' => ['value' => [
                        'amount' => 1000000,
                        'owner_address' => '41'.str_repeat('0', 40),
                        'to_address' => '41'.str_repeat('1', 40),
                    ]],
                ]],
            ],
        ]],
    ], 123);
    $checks = [
        'closest_fresh_transaction_selected' => $claimed?->id === $fresh->id,
        'blockchain_decides_exact_amount' => (float) $claimed?->amount === 555555.654321,
        'selected_transaction_under_ten_seconds' => $claimed?->block_timestamp?->diffInRealSeconds(now()) < 10,
        'authoritative_block_time_used' => isset($extracted[0]) && $extracted[0]['block_timestamp']->getTimestampMs() === $blockTimeMs,
    ];

    echo json_encode(['checks' => $checks], JSON_PRETTY_PRINT).PHP_EOL;
    $exit = in_array(false, $checks, true) ? 1 : 0;
} finally {
    DB::rollBack();
}

exit($exit);
