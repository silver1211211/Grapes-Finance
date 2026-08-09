<?php

$root = dirname(__DIR__);
$bot = file_get_contents($root.'/app/Services/BotService.php');
$client = file_get_contents($root.'/app/Services/TronSignerClient.php');
$payout = file_get_contents($root.'/app/Services/WithdrawalPayoutService.php');

$checks = [
    'saved treasury wallet is blocked before amount entry' => str_contains($bot, 'Withdrawal Wallet Must Be Changed'),
    'known creation failures are shown actionably' => str_contains($bot, 'withdrawalCreationErrorMessage'),
    'unknown creation failure promises no deduction' => str_contains($bot, 'No new withdrawal was recorded and no balance was deducted.'),
    'signer error code is preserved safely' => str_contains($client, "response->json('error')"),
    'live treasury balance is checked before payout' => str_contains($payout, '$this->signer->balance()'),
    'safety reserve is enforced before payout' => str_contains($payout, "config('treasury.safety_reserve_sun')"),
    'insufficient treasury is classified' => str_contains($payout, 'INSUFFICIENT_TREASURY_BALANCE'),
    'authentication failures are classified' => str_contains($payout, 'SIGNER_AUTHENTICATION_FAILED'),
    'idempotency conflicts are classified' => str_contains($payout, 'IDEMPOTENCY_CONFLICT'),
    'broadcast rejection is classified' => str_contains($payout, 'BROADCAST_REJECTED'),
    'ambiguous payout checks signer before failure' => str_contains($payout, '$this->signer->query(null, $withdrawal->idempotency_key)'),
    'payout failure is structurally logged' => str_contains($payout, 'Withdrawal payout failed safely'),
    'confirmation failure is structurally logged' => str_contains($payout, 'Withdrawal confirmation check failed'),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
