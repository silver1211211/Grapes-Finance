<?php

use App\Models\Deposit;
use App\Models\User;
use App\Services\InvestmentService;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

DB::beginTransaction();
try {
    $seed = (string) now()->timestamp.random_int(1000,9999);
    $user = User::create(['telegram_id'=>'94'.$seed,'first_name'=>'Second deposit test','referral_code'=>'SD'.$seed,'channel_joined'=>true]);
    $first = Deposit::create(['user_id'=>$user->id,'telegram_id'=>$user->telegram_id,'amount'=>50,'currency'=>'TRX','status'=>'success','reference'=>'sd-first-'.$seed,'credited'=>true]);
    $second = Deposit::create(['user_id'=>$user->id,'telegram_id'=>$user->telegram_id,'amount'=>0,'currency'=>'TRX','status'=>'pending','reference'=>'sd-second-'.$seed,'credited'=>false]);
    $service = app(InvestmentService::class);
    $below = $service->secondDepositPromotion($user,299.99999999,$second->id);
    if($below['eligible']) throw new RuntimeException('Below-minimum second deposit received promotion.');
    $eligible = $service->secondDepositPromotion($user,300,$second->id);
    if(!$eligible['eligible'] || abs($eligible['investment_amount']-540)>0.00000001 || abs($eligible['bonus_trx']-240)>0.00000001) throw new RuntimeException('Eligible second deposit calculation is incorrect.');
    $advertised=$service->advertisedDepositPromotion(3500);
    if(!$advertised['eligible']||abs($advertised['investment_amount']-14000)>0.00000001||abs($advertised['bonus_trx']-10500)>0.00000001)throw new RuntimeException('Advertised 300% promotion calculation is incorrect.');
    if($service->advertisedDepositPromotion(3499.99999999)['eligible'])throw new RuntimeException('Advertised promotion applied below 3500 TRX.');
    $second->update(['amount'=>300,'status'=>'success','credited'=>true]);
    $third = Deposit::create(['user_id'=>$user->id,'telegram_id'=>$user->telegram_id,'amount'=>0,'currency'=>'TRX','status'=>'pending','reference'=>'sd-third-'.$seed,'credited'=>false]);
    if($service->secondDepositPromotion($user,300,$third->id)['eligible']) throw new RuntimeException('Promotion incorrectly applied to a third deposit.');
    if(abs((float)Deposit::where('user_id',$user->id)->where('status','success')->sum('amount')-350)>0.00000001) throw new RuntimeException('Real deposit total was inflated by bonus.');
    echo "second deposit promotion smoke: OK\n";
} finally { DB::rollBack(); }
