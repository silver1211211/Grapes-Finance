<?php
namespace App\Services;
use App\Models\TreasurySnapshot;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
class TreasuryService {
 public function __construct(private TronSignerClient $signer){}
 public function refresh(): TreasurySnapshot {
  $last=TreasurySnapshot::latest()->first();
  try{$h=$this->signer->health();$b=$this->signer->balance();return TreasurySnapshot::create(['network'=>config('treasury.network'),'address'=>config('treasury.address'),'balance_sun'=>(int)$b['balanceSun'],'signer_healthy'=>(bool)($h['ok']??false),'refreshed_at'=>now()]);}
  catch(\Throwable $signerError){
   try{return TreasurySnapshot::create(['network'=>config('treasury.network'),'address'=>config('treasury.address'),'balance_sun'=>$this->readOnlyBalance(),'signer_healthy'=>false,'refreshed_at'=>now(),'failed_at'=>now(),'safe_error'=>'Signer unavailable; balance refreshed through the read-only provider.']);}
   catch(\Throwable $providerError){return TreasurySnapshot::create(['network'=>config('treasury.network'),'address'=>config('treasury.address'),'balance_sun'=>$last?->balance_sun,'signer_healthy'=>false,'refreshed_at'=>$last?->refreshed_at,'failed_at'=>now(),'safe_error'=>'Signer or provider unavailable.']);}
  }
 }
 private function readOnlyBalance(): int {
  $address=(string)config('treasury.address');
  if($address==='')throw new RuntimeException('Treasury address is not configured.');
  $response=Http::timeout(10)->acceptJson()->get(config('treasury.provider_url').'/v1/accounts/'.$address,['only_confirmed'=>'true']);
  if(!$response->successful())throw new RuntimeException('TRON read-only provider request failed.');
  $account=$response->json('data.0',[]);
  $balance=$account['balance']??0;
  if(!is_numeric($balance)||(int)$balance<0)throw new RuntimeException('TRON read-only provider returned an invalid balance.');
  return (int)$balance;
 }
 public function summary(): array {$s=TreasurySnapshot::latest()->first();$pending=Withdrawal::where('status','pending');$active=Withdrawal::whereIn('status',['processing','broadcasted']);$reserved=(int)Withdrawal::whereIn('status',['pending','processing','broadcasted'])->sum('payout_sun');$bal=(int)($s?->balance_sun??0);$settings=app(SettingsService::class);$rate=(float)$settings->get('trx_usd_rate',0);return ['snapshot'=>$s,'trx_usdt_rate'=>$rate,'trx_usdt_rate_synced_at'=>$settings->get('trx_usd_rate_synced_at'),'trx_usdt_rate_source'=>$settings->get('trx_usd_rate_source'),'balance_usdt'=>($bal/1000000)*$rate,'pending_count'=>(clone $pending)->count(),'pending_gross'=>(clone $pending)->sum('amount'),'pending_net'=>(clone $pending)->sum('net_amount'),'pending_fees'=>(clone $pending)->sum('fee'),'processing_sun'=>(int)(clone $active)->sum('payout_sun'),'broadcast_sun'=>(int)Withdrawal::where('status','broadcasted')->sum('payout_sun'),'reserved_sun'=>$reserved,'projected_after_payout_sun'=>max(0,$bal-$reserved),'available_sun'=>max(0,$bal-$reserved-(int)config('treasury.safety_reserve_sun')),'confirmed_count'=>Withdrawal::where('status','approved')->count(),'confirmed_sun'=>(int)Withdrawal::where('status','approved')->sum('payout_sun'),'review_count'=>Withdrawal::whereIn('status',['failed','review_required'])->count()];}
}
