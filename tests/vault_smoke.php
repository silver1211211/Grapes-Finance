<?php

use App\Models\User;
use App\Services\VaultService;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

DB::beginTransaction();
try{
    $seed=(string)now()->timestamp.random_int(1000,9999);
    $user=User::create(['telegram_id'=>'95'.$seed,'first_name'=>'Vault test','referral_code'=>'VAULT'.$seed,'channel_joined'=>true,'balance'=>0]);
    $service=app(VaultService::class);
    if(abs($service->accrueDeposit($user,100,900000001)-200)>0.00000001)throw new RuntimeException('Deposit did not lock 200%.');
    if($service->accrueDeposit($user,100,900000001)!==0.0)throw new RuntimeException('Deposit retry locked twice.');
    $vault=$service->account($user)->fresh();if((float)$vault->locked_trx!==200.0)throw new RuntimeException('Locked balance is incorrect.');
    if(abs($service->unlockFromReinvestment($user,100,900000002)-25)>0.00000001)throw new RuntimeException('Reinvestment did not unlock 25%.');
    if($service->unlockFromReinvestment($user,100,900000002)!==0.0)throw new RuntimeException('Reinvestment retry unlocked twice.');
    if(abs($service->unlockFromReinvestment($user,1000,900000003)-175)>0.00000001)throw new RuntimeException('Unlock exceeded or failed to consume remaining locked TRX.');
    $vault=$service->account($user)->fresh();if((float)$vault->locked_trx!==0.0||(float)$vault->ready_to_claim_trx!==200.0)throw new RuntimeException('Vault movement is incorrect.');
    $claim=$service->claim($user);if(!$claim['claimed']||abs($claim['amount']-200)>0.00000001||abs($claim['balance']-200)>0.00000001)throw new RuntimeException('Claim failed.');
    $retry=$service->claim($user);if($retry['claimed']||abs((float)$user->fresh()->balance-200)>0.00000001)throw new RuntimeException('Claim retry credited twice.');
    echo "vault smoke: OK\n";
}finally{DB::rollBack();}
