<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$service = app(App\Services\InvestmentService::class);
$availableMethod = new ReflectionMethod($service, 'availableReinvestmentBalance');
$allocationMethod = new ReflectionMethod($service, 'allocateReinvestmentFunds');
$user = new App\Models\User(['balance' => '61.40159783', 'promotional_points' => '2.98234936']);

$available = $availableMethod->invoke($service, $user);
$half = $allocationMethod->invoke($service, 61.40159783, 2.98234936, 32.1919736);
$promotionalOnly = $allocationMethod->invoke($service, 61.40159783, 2.98234936, 2.5);

assert($available === 64.38394719);
assert($half === ['promotional_points_used' => 2.98234936, 'withdrawable_used' => 29.20962424]);
assert($promotionalOnly === ['promotional_points_used' => 2.5, 'withdrawable_used' => 0.0]);

echo "reinvestment promotional points smoke: OK\n";
