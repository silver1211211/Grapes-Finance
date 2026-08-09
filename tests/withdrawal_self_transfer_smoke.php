<?php

$root = dirname(__DIR__);
$service = file_get_contents($root.'/app/Services/WithdrawalService.php');
$payout = file_get_contents($root.'/app/Services/WithdrawalPayoutService.php');
$bot = file_get_contents($root.'/app/Services/BotService.php');

$checks = [
    'request creation blocks treasury destination' => str_contains($service, "Your withdrawal wallet cannot be the Grapes Finance treasury address"),
    'wallet setup blocks treasury destination' => str_contains($bot, 'This wallet cannot be used for withdrawals.'),
    'payout guard identifies self-transfer' => str_contains($payout, "TREASURY_SELF_TRANSFER"),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
