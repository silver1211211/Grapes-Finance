<?php

$source = file_get_contents(__DIR__.'/../app/Services/BotService.php');
$checks = [
    'normal_deposit_handler_present' => str_contains($source, 'private function handleDepositCoinCallback('),
    'premium_selector_deleted' => str_contains($source, "handlePremiumUsdtNetworkPayments(\$user,\$chatId,\$processingId)"),
    'piggy_selector_deleted' => str_contains($source, "handlePiggyUsdtNetworkPayments(\$user,\$chatId,\$bank,\$processingId)"),
    'premium_addresses_combined' => str_contains($source, 'Premium Membership Payment Addresses (USDT):'),
    'piggy_addresses_combined' => str_contains($source, 'Piggy Bank Payment Addresses (USDT):'),
    'premium_purpose_tracked' => str_contains($source, "'payment_purpose'=>'premium_membership'"),
    'piggy_purpose_tracked' => str_contains($source, "'payment_purpose'=>'piggy_bank_claim'"),
    'premium_group_tracked' => str_contains($source, "\$requestGroup='premium_usdt_'"),
    'piggy_group_tracked' => str_contains($source, "\$requestGroup='piggy_usdt_'"),
];
echo json_encode($checks, JSON_PRETTY_PRINT).PHP_EOL;
exit(in_array(false, $checks, true) ? 1 : 0);
