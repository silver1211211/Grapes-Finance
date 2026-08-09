<?php

use App\Models\DemoFakeUser;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

DB::beginTransaction();
try {
    $codes = [];
    for ($i = 0; $i < 100; $i++) {
        $grapesId = (string) (9000000000 + $i);
        $code = DemoFakeUser::generateReferralCode($grapesId);
        $codes[] = $code;
        DemoFakeUser::create([
            'grapes_id' => $grapesId,
            'referral_code' => $code,
            'referral_link' => DemoFakeUser::buildReferralLink($code),
        ]);
    }

    $checks = [
        'all_codes_match_real_format' => collect($codes)->every(fn ($code, $index) => $code === substr($code, 0, 2).(string) (9000000000 + $index) && preg_match('/^[A-Z]{2}[0-9]+$/', $code) === 1),
        'all_codes_are_unique' => count(array_unique($codes)) === count($codes),
        'link_uses_configured_bot' => DemoFakeUser::buildReferralLink($codes[0]) === 'https://t.me/'.config('telegram.bot_username').'?start='.$codes[0],
    ];

    echo json_encode(['checks' => $checks, 'examples' => array_slice($codes, 0, 5)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    $exit = in_array(false, $checks, true) ? 1 : 0;
} finally {
    DB::rollBack();
}

exit($exit);
