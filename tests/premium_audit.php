<?php

use App\Models\PremiumPayment;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

echo json_encode([
    'premium_payments' => PremiumPayment::count(),
    'paid_premium_payments' => PremiumPayment::where('status', 'paid')->count(),
    'premium_users' => User::where('is_premium', true)->count(),
    'premium_image_available' => is_file((string) config('premium.image_path')),
    'premium_price' => (float) config('premium.price_usd'),
    'callback_configured' => config('app.url') === 'https://grapes.adsgalaxy.online',
], JSON_PRETTY_PRINT).PHP_EOL;
