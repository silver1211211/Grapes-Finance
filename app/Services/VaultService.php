<?php

namespace App\Services;

use App\Models\{Transaction,User,VaultAccount,VaultEvent};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VaultService
{
    public function account(User $user): VaultAccount
    {
        return VaultAccount::firstOrCreate(['user_id'=>$user->id],['locked_trx'=>0,'ready_to_claim_trx'=>0]);
    }

    public function accrueDeposit(User $user,float $depositTrx,int $depositId): float
    {
        return DB::transaction(function()use($user,$depositTrx,$depositId){
            $account=VaultAccount::where('user_id',$user->id)->lockForUpdate()->first()??VaultAccount::create(['user_id'=>$user->id]);
            $key="vault_deposit_{$depositId}";
            if(VaultEvent::where('event_key',$key)->exists())return 0.0;
            $bonus=round(max(0,$depositTrx)*2,8);
            $account->increment('locked_trx',$bonus);
            VaultEvent::create(['vault_account_id'=>$account->id,'user_id'=>$user->id,'type'=>'deposit_lock','event_key'=>$key,'amount_trx'=>$bonus,'metadata'=>['deposit_id'=>$depositId,'deposit_trx'=>$depositTrx,'bonus_percent'=>200]]);
            return $bonus;
        });
    }

    public function unlockFromReinvestment(User $user,float $reinvestTrx,int $investmentId): float
    {
        return DB::transaction(function()use($user,$reinvestTrx,$investmentId){
            $account=VaultAccount::where('user_id',$user->id)->lockForUpdate()->first()??VaultAccount::create(['user_id'=>$user->id]);
            $key="vault_reinvest_{$investmentId}";
            if(VaultEvent::where('event_key',$key)->exists())return 0.0;
            $unlock=round(min((float)$account->locked_trx,max(0,$reinvestTrx)*0.25),8);
            $account->decrement('locked_trx',$unlock);$account->increment('ready_to_claim_trx',$unlock);
            VaultEvent::create(['vault_account_id'=>$account->id,'user_id'=>$user->id,'type'=>'reinvest_unlock','event_key'=>$key,'amount_trx'=>$unlock,'metadata'=>['investment_id'=>$investmentId,'reinvest_trx'=>$reinvestTrx,'unlock_percent'=>25]]);
            return $unlock;
        });
    }

    public function claim(User $user): array
    {
        return DB::transaction(function()use($user){
            $account=VaultAccount::where('user_id',$user->id)->lockForUpdate()->first()??VaultAccount::create(['user_id'=>$user->id]);
            $amount=round((float)$account->ready_to_claim_trx,8);
            if($amount<=0)return ['claimed'=>false,'amount'=>0.0,'balance'=>(float)$user->fresh()->balance];
            $lockedUser=User::lockForUpdate()->findOrFail($user->id);$before=(float)$lockedUser->balance;
            $event=VaultEvent::create(['vault_account_id'=>$account->id,'user_id'=>$user->id,'type'=>'claim','event_key'=>'vault_claim_'.Str::uuid(),'amount_trx'=>$amount]);
            $lockedUser->increment('balance',$amount);$account->update(['ready_to_claim_trx'=>0]);
            Transaction::create(['user_id'=>$user->id,'telegram_id'=>$user->telegram_id,'type'=>'vault_claim','amount'=>$amount,'balance_before'=>$before,'balance_after'=>$before+$amount,'description'=>'TRX Vault claim','reference'=>'vault_claim_'.$event->id]);
            return ['claimed'=>true,'amount'=>$amount,'balance'=>$before+$amount];
        });
    }
}
