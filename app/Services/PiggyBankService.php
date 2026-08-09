<?php

namespace App\Services;

use App\Models\PiggyBank;
use App\Models\PiggyBankPayment;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PiggyBankService
{
    public function cycleStart(): Carbon
    {
        return now(config('piggy_bank.timezone'))->startOfWeek(Carbon::MONDAY)->utc();
    }

    public function current(User $user): PiggyBank
    {
        return DB::transaction(function () use ($user) {
            $bank = PiggyBank::where('user_id', $user->id)->lockForUpdate()->first();
            $cycle = $this->cycleStart();
            if (!$bank) return PiggyBank::create(['user_id'=>$user->id,'accumulated_trx'=>0,'cycle_started_at'=>$cycle]);
            if ($bank->cycle_started_at->lt($cycle)) $bank->update(['accumulated_trx'=>0,'cycle_started_at'=>$cycle]);
            return $bank->fresh();
        });
    }

    public function accrue(User $user, float $reinvestedTrx): float
    {
        return DB::transaction(function () use ($user, $reinvestedTrx) {
            $bank = $this->current($user);
            $bank = PiggyBank::lockForUpdate()->findOrFail($bank->id);
            $new = min((float) config('piggy_bank.maximum_trx'), (float) $bank->accumulated_trx + ($reinvestedTrx * (float) config('piggy_bank.reinvest_multiplier')));
            $bank->update(['accumulated_trx'=>$new]);
            return $new;
        });
    }

    public function claim(PiggyBankPayment $payment, float $paidTrx): array
    {
        return DB::transaction(function () use ($payment, $paidTrx) {
            $payment = PiggyBankPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'paid') return ['credited'=>false,'amount'=>(float)$payment->bonus_trx,'user'=>User::find($payment->user_id)];
            $bank = PiggyBank::lockForUpdate()->findOrFail($payment->piggy_bank_id);
            $user = User::lockForUpdate()->findOrFail($payment->user_id);
            $reference = 'piggy_bank_claim_'.$payment->reference;
            if (!$bank->cycle_started_at->equalTo($payment->cycle_started_at)) {
                $payment->update(['status'=>'paid','paid_at'=>now(),'metadata'=>array_merge($payment->metadata??[],['claim_result'=>'weekly_cycle_expired'])]);
                return ['credited'=>false,'amount'=>0.0,'user'=>$user];
            }
            $amount = min((float)$payment->bonus_trx, (float)$bank->accumulated_trx);
            if ($amount <= 0 || Transaction::where('reference',$reference)->exists()) {
                $payment->update(['status'=>'paid','paid_at'=>$payment->paid_at ?? now()]);
                return ['credited'=>false,'amount'=>$amount,'user'=>$user];
            }
            $before=(float)$user->balance; $user->increment('balance',$amount);
            $withdrawalLimitIncrease=round($paidTrx*1.20,8);
            $user->increment('withdrawal_limit_bonus',$withdrawalLimitIncrease);
            Transaction::create(['user_id'=>$user->id,'telegram_id'=>$user->telegram_id,'type'=>'piggy_bank_claim','amount'=>$amount,'balance_before'=>$before,'balance_after'=>$before+$amount,'description'=>'Piggy Bank weekly bonus claim','reference'=>$reference]);
            $bank->update(['accumulated_trx'=>max(0,(float)$bank->accumulated_trx-$amount)]);
            $payment->update(['status'=>'paid','paid_at'=>now(),'metadata'=>array_merge($payment->metadata??[],['paid_trx'=>$paidTrx,'withdrawal_limit_increase_trx'=>$withdrawalLimitIncrease])]);
            return ['credited'=>true,'amount'=>$amount,'user'=>$user];
        });
    }
}
