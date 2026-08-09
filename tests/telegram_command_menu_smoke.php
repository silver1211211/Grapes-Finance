<?php

$root = dirname(__DIR__);
$bot = file_get_contents($root.'/app/Services/BotService.php');
$command = file_get_contents($root.'/app/Console/Commands/SyncTelegramCommands.php');

$checks = [
    'deposit slash command is globally routed' => str_contains($bot, "case '/deposit': \$this->handleDeposit"),
    'deposit slash command is routed inside the gate' => str_contains($bot, "\$text === '/deposit'"),
    'admin balance treasury interception is removed' => !str_contains($bot, "\$text === '/balance' && \$this->isTreasuryAdmin"),
    'balance uses normal account handler' => str_contains($bot, "case '/balance': \$this->handleBalance"),
    'treasury remains a separate command' => str_contains($bot, "case '/treasury': \$this->handleTreasuryCommand"),
    'deposit is in Telegram command menu' => str_contains($command, "['command' => 'deposit'"),
    'admin commands use chat scope' => str_contains($command, "['type' => 'chat', 'chat_id' => \$adminId]"),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}
