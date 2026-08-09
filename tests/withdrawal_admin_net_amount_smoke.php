<?php

$view = file_get_contents(dirname(__DIR__).'/resources/views/admin/withdrawals/index.blade.php');
$service = file_get_contents(dirname(__DIR__).'/app/Services/WithdrawalService.php');

if (!str_contains($view, "\$w->net_amount ?? max(0, \$w->amount - \$w->fee)")) {
    fwrite(STDERR, "FAIL: Amount column does not display the post-fee payout.\n");
    exit(1);
}

if (!str_contains($view, "\$w->total_deducted ?? \$w->amount")) {
    fwrite(STDERR, "FAIL: Total column no longer displays the full deduction.\n");
    exit(1);
}

echo "PASS: Amount displays net payout and Total displays gross deduction.\n";

if (!str_contains($service, '"💰 <b>Amount:</b> {$netAmount} TRX')) {
    fwrite(STDERR, "FAIL: Telegram admin status card does not display net payout.\n");
    exit(1);
}

echo "PASS: Telegram admin status card displays the post-fee payout.\n";
