<?php

use App\Models\Deposit;
use App\Models\Investment;
use App\Models\Withdrawal;
use App\Services\NotificationService;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$deposit = Deposit::query()->whereNotNull('blockchain_txid')->latest('id')->firstOrFail();
$investmentId = data_get($deposit->metadata, 'auto_investment_id');
$investment = Investment::with('user')->findOrFail($investmentId);
$notifications = $app->make(NotificationService::class);
$depositMessage = $notifications->formatDepositNotification($investment, $investment->user);

$withdrawal = new Withdrawal([
    'telegram_id' => $investment->user->telegram_id,
    'amount' => 25,
    'txid' => str_repeat('b', 64),
]);
$withdrawalMessage = $notifications->formatWithdrawalNotification($withdrawal, $investment->user);
$referralLink = app(\App\Services\ReferralService::class)->getReferralLink($investment->user);

$checks = [
    'oxapay_exact_hash_in_message' => str_contains($depositMessage, (string) $deposit->blockchain_txid),
    'oxapay_network_explorer_is_correct' => str_contains($depositMessage, 'https://bscscan.com/tx/'.rawurlencode((string) $deposit->blockchain_txid)),
    'deposit_uses_real_received_amount' => str_contains($depositMessage, '<b>Tokens:</b> '.number_format((float) $deposit->amount, 2).' TRX'),
    'treasury_exact_hash_in_message' => str_contains($withdrawalMessage, str_repeat('b', 64)),
    'treasury_uses_tronscan' => str_contains($withdrawalMessage, 'https://tronscan.org/#/transaction/'.str_repeat('b', 64)),
    'deposit_keeps_referral_link' => str_contains($depositMessage, $referralLink),
    'withdrawal_keeps_referral_link' => str_contains($withdrawalMessage, $referralLink),
];

echo json_encode(['checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
exit(in_array(false, $checks, true) ? 1 : 0);
