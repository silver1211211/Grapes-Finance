<?php

use App\Models\PiggyBankPayment;
use App\Models\User;
use App\Services\PiggyBankService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

DB::beginTransaction();
try {
    $user = User::firstOrFail();
    $service = app(PiggyBankService::class);
    $bank = $service->current($user);
    $bank->update(['accumulated_trx'=>0, 'cycle_started_at'=>$service->cycleStart()]);
    $afterAccrual = $service->accrue($user, 10);
    $payment = PiggyBankPayment::create([
        'user_id'=>$user->id, 'piggy_bank_id'=>$bank->id,
        'telegram_id'=>(string)$user->telegram_id, 'cycle_started_at'=>$service->cycleStart(),
        'bonus_trx'=>50, 'price_usd'=>68.98, 'pay_currency'=>'TRX',
        'reference'=>'verify_piggy_'.Str::random(16), 'status'=>'pending',
    ]);
    $before = (float)$user->fresh()->balance;
    $limitBefore = (float)$user->fresh()->withdrawal_limit_bonus;
    $first = $service->claim($payment, 50);
    $retry = $service->claim($payment, 50);
    $after = (float)$user->fresh()->balance;
    $checks = [
        'accrual_10_becomes_50' => $afterAccrual === 50.0,
        'first_claim_credited' => $first['credited'] === true,
        'retry_not_credited' => $retry['credited'] === false,
        'balance_credited_once' => abs(($after-$before)-50) < 0.000001,
        'withdrawal_limit_increased_120_percent_once' => abs(((float)$user->fresh()->withdrawal_limit_bonus-$limitBefore)-60) < 0.000001,
    ];
    echo json_encode($checks, JSON_PRETTY_PRINT).PHP_EOL;
    $exitCode = in_array(false, $checks, true) ? 1 : 0;
} finally {
    DB::rollBack();
}
exit($exitCode);
