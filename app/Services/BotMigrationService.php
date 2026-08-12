<?php

namespace App\Services;

use App\Models\BotVersion;
use App\Models\BotVersionUserBalance;
use App\Models\Deposit;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Investment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class BotMigrationService
{
    public const MINIMUM_RESTORE_DEPOSIT = 50.0;

    public function ensureCurrentVersion(): BotVersion
    {
        if ($current = BotVersion::current()) return $current;

        return DB::transaction(function () {
            return BotVersion::where('is_current', true)->lockForUpdate()->first()
                ?? BotVersion::create([
                    'version_number' => 1,
                    'bot_username' => ltrim((string) config('telegram.bot_username'), '@'),
                    'bot_token' => (string) config('telegram.bot_token'),
                    'webhook_key' => Str::random(64),
                    'is_current' => true,
                    'activated_at' => now(),
                ]);
        });
    }

    public function inspectToken(string $token): array
    {
        $response = Http::connectTimeout(8)->timeout(15)->post("https://api.telegram.org/bot{$token}/getMe");
        $json = $response->json();
        if (!is_array($json) || !($json['ok'] ?? false) || empty($json['result']['username'])) {
            throw new \RuntimeException('Telegram could not validate this bot token.');
        }
        return ['username' => ltrim((string) $json['result']['username'], '@')];
    }

    public function activate(string $token, string $username): BotVersion
    {
        $originalEnv = file_get_contents(base_path('.env'));
        try {
            return DB::transaction(function () use ($token, $username) {
            $current = BotVersion::where('is_current', true)->lockForUpdate()->firstOrFail();
            if (strcasecmp($current->bot_username, $username) === 0) {
                throw new \RuntimeException('That bot is already the current version.');
            }

            $next = BotVersion::create([
                'version_number' => $current->version_number + 1,
                'bot_username' => $username,
                'bot_token' => $token,
                'webhook_key' => Str::random(64),
                'is_current' => true,
                'activated_at' => now(),
            ]);
            $current->update(['is_current' => false, 'deactivated_at' => now()]);

            User::query()->select(['id', 'balance'])->orderBy('id')->chunkById(500, function ($users) use ($current, $next) {
                $rows = $users->map(fn ($user) => [
                    'user_id' => $user->id,
                    'originating_bot_version_id' => $current->id,
                    'target_bot_version_id' => $next->id,
                    'legacy_available_balance' => $user->balance,
                    'created_at' => now(), 'updated_at' => now(),
                ])->all();
                BotVersionUserBalance::insertOrIgnore($rows);
                User::whereIn('id', $users->pluck('id'))->update([
                    'balance' => 0, 'promotional_points' => 0, 'withdrawal_limit_bonus' => 0,
                ]);
            });
            Investment::where('status', 'pending')->update(['status' => 'cancelled']);

            $baseUrl = rtrim((string) config('app.url'), '/');
            $secret = (string) config('telegram.webhook_secret');
            $oldWebhook = $baseUrl.'/webhook/telegram/version/'.$current->webhook_key;
            $newWebhook = $baseUrl.'/webhook/telegram';
            $oldResult = Http::asForm()->timeout(20)->post('https://api.telegram.org/bot'.$current->bot_token.'/setWebhook', [
                'url' => $oldWebhook, 'secret_token' => $secret, 'drop_pending_updates' => false,
            ])->json();
            $newResult = Http::asForm()->timeout(20)->post('https://api.telegram.org/bot'.$token.'/setWebhook', [
                'url' => $newWebhook, 'secret_token' => $secret, 'drop_pending_updates' => false,
            ])->json();
            if (!($oldResult['ok'] ?? false) || !($newResult['ok'] ?? false)) {
                throw new \RuntimeException('Telegram rejected the version webhook change.');
            }
            $this->replaceEnvValues(['TELEGRAM_BOT_TOKEN' => $token, 'TELEGRAM_BOT_USERNAME' => $username]);

            return $next;
            }, 3);
        } catch (\Throwable $e) {
            if (is_string($originalEnv)) file_put_contents(base_path('.env'), $originalEnv, LOCK_EX);
            throw $e;
        }
    }

    private function replaceEnvValues(array $values): void
    {
        $path = base_path('.env');
        $content = (string) file_get_contents($path);
        foreach ($values as $key => $value) {
            $line = $key.'="'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            $content = preg_match($pattern, $content)
                ? preg_replace($pattern, $line, $content)
                : rtrim($content).PHP_EOL.$line.PHP_EOL;
        }
        $tmp = $path.'.bot-version-'.Str::random(12);
        file_put_contents($tmp, $content, LOCK_EX);
        chmod($tmp, fileperms($path) & 0777);
        if (!rename($tmp, $path)) throw new \RuntimeException('Could not atomically update bot configuration.');
    }

    public function sendRestoreNoticeIfEligible(User $user, int $chatId, TelegramService $telegram): bool
    {
        $current = BotVersion::current();
        if (!$current) return false;
        $legacy = BotVersionUserBalance::where('user_id', $user->id)
            ->where('target_bot_version_id', $current->id)->whereNull('restored_at')->first();
        if (!$legacy || $legacy->notice_shown_at) return false;

        $sent = $telegram->sendMessage($chatId,
            "🍇🍇🍇🍇🍇🍇🍇🍇 <b>RESTORE YOUR GRAPES BALANCE</b>\n\n" .
            "Your previous Grapes balance has been saved.\n\n" .
            "Deposit at least <b>50 TRX</b> as your first qualifying deposit on this new version to restore your previous <b>Available Balance</b>.\n\n" .
            "Your deposit is <b>NOT a fee</b>. It remains a normal Grapes deposit.\n\n" .
            "Only your previous <b>Available Balance</b> will be restored.\n" .
            "Your previous deposit history, referral progress and withdrawal limit will NOT be restored.\n\n" .
            "All withdrawal requirements start fresh on this new version."
        );
        if ($sent['ok'] ?? false) $legacy->update(['notice_shown_at' => now()]);
        return (bool) ($sent['ok'] ?? false);
    }

    public function restoreForQualifyingDeposit(User $user, Deposit $deposit, float $realTrx): float
    {
        if ($realTrx < self::MINIMUM_RESTORE_DEPOSIT) return 0.0;
        $current = BotVersion::current();
        if (!$current) return 0.0;

        $legacy = BotVersionUserBalance::where('user_id', $user->id)
            ->where('target_bot_version_id', $current->id)->lockForUpdate()->first();
        if (!$legacy || $legacy->restored_at || $legacy->restoration_deposit_id) return 0.0;

        $amount = (float) $legacy->legacy_available_balance;
        if ($amount > 0) {
            $before = (float) $user->balance;
            $user->increment('balance', $amount);
            Transaction::create([
                'user_id' => $user->id, 'telegram_id' => $user->telegram_id,
                'type' => 'legacy_balance_restore', 'amount' => $amount,
                'balance_before' => $before, 'balance_after' => $before + $amount,
                'description' => 'Available Balance restored for bot version '.$current->version_number,
                'reference' => 'bot_version_restore_'.$current->id.'_'.$user->id,
                'metadata' => ['bot_version_id' => $current->id, 'deposit_id' => $deposit->id],
            ]);
        }
        $legacy->update(['restoration_deposit_id' => $deposit->id, 'restored_at' => now()]);
        return $amount;
    }
}
