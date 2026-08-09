<?php

use App\Http\Controllers\Admin\DashboardController;

require dirname(__DIR__) . '/vendor/autoload.php';
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag());

$start = microtime(true);
$view = $app->call([$app->make(DashboardController::class), 'index']);
$html = $view->render();

echo json_encode([
    'render_ms' => round((microtime(true) - $start) * 1000, 2),
    'bytes' => strlen($html),
    'raw_blade' => str_contains($html, '{{') || str_contains($html, '@if'),
], JSON_PRETTY_PRINT) . PHP_EOL;
