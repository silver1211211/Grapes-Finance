<?php

use App\Models\Investment;
use App\Models\Plan;
use App\Models\User;
use App\Services\InvestmentBoostService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

DB::beginTransaction();
try {
    $seed = (string) now()->timestamp.random_int(1000, 9999);
    $owner = User::create(['telegram_id' => '91'.$seed, 'first_name' => 'Boost owner', 'referral_code' => 'BOOST'.$seed, 'channel_joined' => true]);
    $first = User::create(['telegram_id' => '92'.$seed, 'first_name' => 'First referral', 'referral_code' => 'FIRST'.$seed, 'referred_by' => $owner->referral_code, 'referral_parent_id' => $owner->id, 'channel_joined' => true]);
    $second = User::create(['telegram_id' => '93'.$seed, 'first_name' => 'Second referral', 'referral_code' => 'SECOND'.$seed, 'referred_by' => $owner->referral_code, 'referral_parent_id' => $owner->id, 'channel_joined' => true]);
    $plan = Plan::firstOrFail();
    $investment = Investment::create(['user_id'=>$owner->id,'telegram_id'=>$owner->telegram_id,'plan_id'=>$plan->id,'amount'=>10,'expected_return'=>10,'duration_hours'=>12,'due_at'=>now()->addHours(12),'status'=>'pending','unique_reference'=>'boost-smoke-'.Str::uuid()]);
    $service = app(InvestmentBoostService::class);
    $code = "c{$owner->telegram_id}_{$investment->id}";
    if (!$service->parseCode($code)) throw new RuntimeException('Active boost link was not recognized.');
    if (!$service->registerPending($first,$investment,$owner)) throw new RuntimeException('First referral was not registered.');
    $one = $service->applyPendingFor($first);
    if (!$one || abs($one['after'] - 21600) > 5) throw new RuntimeException('First boost did not halve 12 hours to about 6 hours.');
    if ($service->applyPendingFor($first) !== null) throw new RuntimeException('Duplicate confirmation applied a boost twice.');
    if (!$service->registerPending($second,$investment->fresh(),$owner)) throw new RuntimeException('Second referral was not registered.');
    $two = $service->applyPendingFor($second);
    if (!$two || abs($two['after'] - 10800) > 5) throw new RuntimeException('Second boost did not halve the current remaining time to about 3 hours.');
    if ($service->appliedCount($investment) !== 2) throw new RuntimeException('Applied boost count is incorrect.');
    $investment->update(['due_at'=>now()->subSecond()]);
    if ($service->parseCode($code) !== null) throw new RuntimeException('Expired boost link remained active.');
    echo "investment boost smoke: OK\n";
} finally {
    DB::rollBack();
}
