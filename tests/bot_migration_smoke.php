<?php

use App\Http\Controllers\Bot\LegacyBotWebhookController;
use App\Models\BotVersion;
use App\Models\BotVersionUserBalance;
use App\Models\Deposit;
use App\Models\User;
use App\Services\BotMigrationService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

class MigrationSmokeTelegram extends TelegramService {
    public int $sent = 0;
    public function __construct() {}
    public function sendMessage(string|int $chatId, string $text, array $extra = []): ?array { $this->sent++; return ['ok' => true]; }
}

$checks = [];
DB::beginTransaction();
try {
    $current = BotVersion::current() ?? throw new RuntimeException('No current bot version.');
    $user = User::latest('id')->firstOrFail();

    BotVersionUserBalance::where('user_id', $user->id)->where('target_bot_version_id', $current->id)->delete();
    $telegram = new MigrationSmokeTelegram();
    $migration = app(BotMigrationService::class);
    $checks['brand_new_user_gets_no_restore_notice'] = !$migration->sendRestoreNoticeIfEligible($user, 123, $telegram) && $telegram->sent === 0;

    $legacy = BotVersionUserBalance::create([
        'user_id' => $user->id, 'originating_bot_version_id' => $current->id,
        'target_bot_version_id' => $current->id, 'legacy_available_balance' => 12.5,
    ]);
    $firstNotice = $migration->sendRestoreNoticeIfEligible($user, 123, $telegram);
    $secondNotice = $migration->sendRestoreNoticeIfEligible($user, 123, $telegram);
    $checks['legacy_notice_is_one_time'] = $firstNotice && !$secondNotice && $telegram->sent === 1 && $legacy->fresh()->notice_shown_at !== null;

    $deposit = Deposit::latest('id')->firstOrFail();
    $before = (float) $user->fresh()->balance;
    $firstRestore = $migration->restoreForQualifyingDeposit($user->fresh(), $deposit, 50.0);
    $secondRestore = $migration->restoreForQualifyingDeposit($user->fresh(), $deposit, 50.0);
    $checks['restore_is_atomic_and_idempotent'] = abs($firstRestore - 12.5) < 0.00000001 && $secondRestore === 0.0
        && abs((float)$user->fresh()->balance - ($before + 12.5)) < 0.00000001;

    $old = BotVersion::create([
        'version_number' => $current->version_number + 1000, 'bot_username' => 'MigrationSmokeOldBot',
        'bot_token' => '123456789:smoke-token-not-real', 'webhook_key' => str_repeat('a', 64),
        'is_current' => false, 'activated_at' => now()->subDay(), 'deactivated_at' => now(),
    ]);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);
    $request = Request::create('/webhook/telegram/version/'.$old->webhook_key, 'POST', [
        'message' => ['text' => '/start', 'chat' => ['id' => 123]],
    ], [], [], ['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN' => config('telegram.webhook_secret')]);
    app(LegacyBotWebhookController::class)->handle($request, $old->webhook_key);
    $checks['old_bot_start_sends_exactly_two_redirect_messages'] = count(Http::recorded()) === 2;
} finally {
    DB::rollBack();
}

echo json_encode($checks, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit(in_array(false, $checks, true) ? 1 : 0);
