<?php

$root = dirname(__DIR__);
$bot = file_get_contents($root.'/app/Services/BotService.php');
$withdrawals = file_get_contents($root.'/app/Services/WithdrawalService.php');
$payout = file_get_contents($root.'/app/Services/WithdrawalPayoutService.php');
$commands = file_get_contents($root.'/app/Console/Commands/SyncTelegramCommands.php');

$checks = [
    '/balance opens My Account' => str_contains($bot, "case '/balance': \$this->handleMyAccount"),
    'only singular /promotion route remains' => str_contains($bot, "case '/promotion':") && !str_contains($bot, "case '/promotions':") && !str_contains($bot, "case '/promption':"),
    'removed promotion aliases are absent from menu' => !str_contains($commands, "['command' => 'promotions'") && !str_contains($commands, "['command' => 'promption'"),
    'admin Telegram card buttons are removed after status change' => str_contains($withdrawals, "'inline_keyboard' => []"),
    'rejection records processing origin' => str_contains($withdrawals, "'processing_source'       => \$source"),
    'Telegram admin outcome is origin restricted' => str_contains($withdrawals, "processing_source !== 'telegram_admin'"),
    'payout flow synchronizes admin outcome' => str_contains($payout, 'notifyTelegramAdminOutcome('),
    'rejected amount is refunded' => str_contains($withdrawals, "\$user->increment('balance', \$totalDeducted)"),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
