<?php
namespace App\Services;

use App\Models\{LuckyDraw,LuckyDrawCreditEvent,LuckyDrawTicket,LuckyDrawWinner,Transaction,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LuckyDrawService
{
    public function current(): LuckyDraw
    {
        $draw=LuckyDraw::where('status','open')->orderByDesc('draw_number')->first();
        if($draw)return $draw;
        return DB::transaction(function(){
            $existing=LuckyDraw::where('status','open')->lockForUpdate()->first();if($existing)return $existing;
            $tz=config('lucky_draw.timezone');$local=now($tz);$start=$local->copy()->startOfDay()->utc();$end=$local->copy()->endOfDay()->utc();
            $number=max((int)config('lucky_draw.first_draw_number'),(int)LuckyDraw::max('draw_number')+1);
            return LuckyDraw::create(['draw_number'=>$number,'starts_at'=>$start,'ends_at'=>$end,'minimum_tickets'=>config('lucky_draw.minimum_tickets'),'status'=>'open']);
        });
    }

    public function creditReferral(User $user,int $referredUserId): bool
    {
        return DB::transaction(function()use($user,$referredUserId){$ref='lucky_referral_'.$referredUserId;if(LuckyDrawCreditEvent::where('reference',$ref)->exists())return false;$locked=User::lockForUpdate()->findOrFail($user->id);$locked->increment('lucky_draw_credits');LuckyDrawCreditEvent::create(['user_id'=>$locked->id,'credits'=>1,'source'=>'referral','reference'=>$ref,'metadata'=>['referred_user_id'=>$referredUserId]]);return true;});
    }

    public function purchase(User $user,int $quantity): array
    {
        if($quantity<1)throw new \RuntimeException('Select at least 1 ticket.');
        return DB::transaction(function()use($user,$quantity){
            $draw=LuckyDraw::where('status','open')->lockForUpdate()->first()??$this->current();
            $locked=User::lockForUpdate()->findOrFail($user->id);
            $maximum=(int)config('lucky_draw.max_tickets_per_user',10);
            $owned=LuckyDrawTicket::where('lucky_draw_id',$draw->id)->where('user_id',$locked->id)->count();
            if($owned+$quantity>$maximum)throw new \RuntimeException("You can hold a maximum of {$maximum} tickets in each Lucky Draw. You currently have {$owned} ticket(s) in this draw.");
            if((int)$locked->lucky_draw_credits<$quantity)throw new \RuntimeException('You do not have enough credits for that many tickets.');
            $locked->decrement('lucky_draw_credits',$quantity);
            LuckyDrawCreditEvent::create(['user_id'=>$locked->id,'credits'=>-$quantity,'source'=>'ticket_purchase','reference'=>'lucky_purchase_'.Str::uuid(),'metadata'=>['draw_id'=>$draw->id]]);
            $tickets=[];
            for($i=0;$i<$quantity;$i++){$tickets[]=LuckyDrawTicket::create(['lucky_draw_id'=>$draw->id,'user_id'=>$locked->id,'ticket_number'=>$this->ticketNumber($draw)]);}
            return ['draw'=>$draw,'tickets'=>$tickets,'credits'=>(int)$locked->fresh()->lucky_draw_credits];
        });
    }

    private function ticketNumber(LuckyDraw $draw): string {do{$code='D'.random_int(1000,9999).'-'.random_int(1000,9999);}while(LuckyDrawTicket::where('ticket_number',$code)->exists());return $code;}

    public function prizeFor(int $position): float {if($position<=3)return (float)config("lucky_draw.prizes.{$position}");if($position<=20)return (float)config('lucky_draw.fourth_to_twentieth');if($position<=50)return (float)config('lucky_draw.twenty_first_to_fiftieth');return (float)config('lucky_draw.fifty_first_to_hundredth');}

    public function settleDue(): array
    {
        $notifications=[];
        foreach(LuckyDraw::where('status','open')->where('ends_at','<=',now())->get() as $candidate){$result=DB::transaction(function()use($candidate){$draw=LuckyDraw::lockForUpdate()->find($candidate->id);if(!$draw||$draw->status!=='open')return [];$count=LuckyDrawTicket::where('lucky_draw_id',$draw->id)->count();$nextStart=$draw->ends_at->copy()->addSecond();$nextEnd=$nextStart->copy()->addDay()->subSecond();$next=LuckyDraw::create(['draw_number'=>$draw->draw_number+1,'starts_at'=>$nextStart,'ends_at'=>$nextEnd,'minimum_tickets'=>$draw->minimum_tickets,'status'=>'open','has_rollover'=>$count<$draw->minimum_tickets,'rolled_over_from_id'=>$count<$draw->minimum_tickets?$draw->id:null]);if($count<$draw->minimum_tickets){LuckyDrawTicket::where('lucky_draw_id',$draw->id)->update(['lucky_draw_id'=>$next->id,'rolled_over'=>true]);$draw->update(['status'=>'rolled_over','settled_at'=>now()]);return [];}$ids=LuckyDrawTicket::where('lucky_draw_id',$draw->id)->pluck('id')->all();shuffle($ids);$ids=array_slice($ids,0,min(100,count($ids)));$notices=[];foreach($ids as $index=>$id){$position=$index+1;$ticket=LuckyDrawTicket::findOrFail($id);$user=User::lockForUpdate()->findOrFail($ticket->user_id);$prize=$this->prizeFor($position);$reference="lucky_draw_{$draw->id}_position_{$position}";if(Transaction::where('reference',$reference)->exists())continue;$before=(float)$user->balance;$user->increment('balance',$prize);Transaction::create(['user_id'=>$user->id,'telegram_id'=>$user->telegram_id,'type'=>'lucky_draw_prize','amount'=>$prize,'balance_before'=>$before,'balance_after'=>$before+$prize,'description'=>"Lucky Draw No. {$draw->draw_number} prize",'reference'=>$reference,'metadata'=>['ticket'=>$ticket->ticket_number,'position'=>$position]]);LuckyDrawWinner::create(['lucky_draw_id'=>$draw->id,'lucky_draw_ticket_id'=>$ticket->id,'user_id'=>$user->id,'position'=>$position,'prize_trx'=>$prize,'transaction_reference'=>$reference]);$notices[]=['telegram_id'=>$user->telegram_id,'draw'=>$draw->draw_number,'ticket'=>$ticket->ticket_number,'position'=>$position,'prize'=>$prize];}$draw->update(['status'=>'completed','settled_at'=>now()]);return $notices;});$notifications=array_merge($notifications,$result);}
        return $notifications;
    }
}
