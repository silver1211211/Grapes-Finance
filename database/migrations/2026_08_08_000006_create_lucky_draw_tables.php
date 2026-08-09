<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn(Blueprint $t) => $t->unsignedInteger('lucky_draw_credits')->default(0)->index());
        Schema::create('lucky_draws', function(Blueprint $t){$t->id();$t->unsignedBigInteger('draw_number')->unique();$t->timestamp('starts_at');$t->timestamp('ends_at')->index();$t->unsignedInteger('minimum_tickets')->default(2000);$t->string('status',24)->default('open')->index();$t->boolean('has_rollover')->default(false);$t->foreignId('rolled_over_from_id')->nullable()->index();$t->timestamp('settled_at')->nullable();$t->timestamps();});
        Schema::create('lucky_draw_tickets', function(Blueprint $t){$t->id();$t->foreignId('lucky_draw_id')->index();$t->foreignId('user_id')->index();$t->string('ticket_number')->unique();$t->boolean('rolled_over')->default(false);$t->timestamps();});
        Schema::create('lucky_draw_winners', function(Blueprint $t){$t->id();$t->foreignId('lucky_draw_id')->index();$t->foreignId('lucky_draw_ticket_id')->unique();$t->foreignId('user_id')->index();$t->unsignedInteger('position');$t->decimal('prize_trx',20,8);$t->string('transaction_reference')->unique();$t->timestamps();$t->unique(['lucky_draw_id','position']);});
        Schema::create('lucky_draw_credit_events', function(Blueprint $t){$t->id();$t->foreignId('user_id')->index();$t->integer('credits');$t->string('source');$t->string('reference')->unique();$t->json('metadata')->nullable();$t->timestamps();});
        foreach (DB::table('users')->whereNotNull('referral_parent_id')->select('id','referral_parent_id')->cursor() as $referred) {
            DB::table('users')->where('id',$referred->referral_parent_id)->increment('lucky_draw_credits');
            DB::table('lucky_draw_credit_events')->insert(['user_id'=>$referred->referral_parent_id,'credits'=>1,'source'=>'referral','reference'=>'lucky_referral_'.$referred->id,'metadata'=>json_encode(['referred_user_id'=>$referred->id]),'created_at'=>now(),'updated_at'=>now()]);
        }
    }
    public function down(): void {Schema::dropIfExists('lucky_draw_credit_events');Schema::dropIfExists('lucky_draw_winners');Schema::dropIfExists('lucky_draw_tickets');Schema::dropIfExists('lucky_draws');Schema::table('users',fn(Blueprint $t)=>$t->dropColumn('lucky_draw_credits'));}
};
