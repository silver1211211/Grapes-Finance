<?php
namespace App\Services;
use App\Models\PremiumPayment;use App\Models\User;use Illuminate\Support\Facades\DB;use Illuminate\Support\Facades\Log;
class PremiumService {
 public function activate(User $user,string $source,?PremiumPayment $payment=null):bool{return DB::transaction(function()use($user,$source,$payment){$locked=User::lockForUpdate()->findOrFail($user->id);if($locked->is_premium){if($payment&&$payment->status!=='paid')$payment->update(['status'=>'paid','paid_at'=>$payment->paid_at??now()]);return false;}$locked->update(['is_premium'=>true,'premium_activated_at'=>now(),'premium_source'=>$source]);if($payment)$payment->update(['status'=>'paid','paid_at'=>now()]);Log::info('Premium membership activated',['user_id'=>$locked->id,'source'=>$source,'premium_payment_id'=>$payment?->id]);return true;});}
 public function deactivate(User $user,string $source='admin'):bool{return DB::transaction(function()use($user,$source){$locked=User::lockForUpdate()->findOrFail($user->id);if(!$locked->is_premium)return false;$locked->update(['is_premium'=>false,'premium_activated_at'=>null,'premium_source'=>$source]);return true;});}
}
