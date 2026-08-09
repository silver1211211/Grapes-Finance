<?php

$controller = file_get_contents(__DIR__ . '/../app/Http/Controllers/Admin/WithdrawalController.php');
$view = file_get_contents(__DIR__ . '/../resources/views/admin/withdrawals/index.blade.php');
$bot = file_get_contents(__DIR__ . '/../app/Services/BotService.php');
$treasury = file_get_contents(__DIR__ . '/../app/Services/TreasuryService.php');

$checks = [
    'batch_password_required' => substr_count($controller, '$this->validatePayoutPassword($request);') >= 2,
    'password_hash_checked' => str_contains($controller, 'Hash::check'),
    'modal_present' => str_contains($view, 'id="payout-modal"'),
    'summary_present' => str_contains($view, 'Balance after payout'),
    'password_not_exposed' => !str_contains($view, 'admin_password_hash'),
    'projected_balance_calculated' => str_contains($treasury, "'projected_after_payout_sun'=>max(0,\$bal-\$reserved)"),
    'telegram_uses_projected_balance' => str_contains($bot, 'projected_after_payout_sun'),
];

echo json_encode($checks, JSON_PRETTY_PRINT) . PHP_EOL;
exit(in_array(false, $checks, true) ? 1 : 0);
