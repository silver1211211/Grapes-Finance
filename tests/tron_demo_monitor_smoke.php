<?php

use App\Models\DemoBlockchainTransfer;
use App\Services\DemoActivityService;
use App\Support\TronAddress;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$transfer = DemoBlockchainTransfer::query()->latest('id')->first();
$service = $app->make(DemoActivityService::class);
$sampleTxid = str_repeat('a', 64);
$message = $service->formatDepositMessage('123456789', 12.345678, 4.20, 'https://t.me/example?start=test', $sampleTxid);

$checks = [
    'captured_relevant_transfer' => $transfer !== null,
    'txid_is_valid' => $transfer && preg_match('/^[0-9a-f]{64}$/', $transfer->txid) === 1,
    'amount_is_positive' => $transfer && (float) $transfer->amount > 0,
    'from_address_is_valid' => $transfer && TronAddress::isValid($transfer->from_address),
    'to_address_is_valid' => $transfer && TronAddress::isValid($transfer->to_address),
    'txid_is_clickable' => str_contains($message, '<a href="https://tronscan.org/#/transaction/'.$sampleTxid.'">'.$sampleTxid.'</a>'),
    'grapes_preview_link_remains' => str_contains($message, 'https://t.me/example?start=test'),
];

echo json_encode([
    'checks' => $checks,
    'sample' => $transfer?->only(['block_number', 'amount', 'from_address', 'to_address', 'txid']),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

exit(in_array(false, $checks, true) ? 1 : 0);
