<?php
namespace App\Console\Commands;

use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Console\Command;

class CheckTelegramUserAccess extends Command
{
    protected $signature = 'telegram:check-user-access {--limit=0}';
    protected $description = 'Refresh whether registered users can still access the Telegram bot';

    public function handle(TelegramService $telegram): int
    {
        if (!$telegram->tokenIsSet()) { $this->error('Telegram bot token is not configured.'); return self::FAILURE; }

        $query = User::query()->orderByRaw('bot_access_checked_at IS NULL DESC')->orderBy('bot_access_checked_at')->orderBy('id');
        $limit = max(0, (int) $this->option('limit'));
        if ($limit > 0) $query->limit($limit);
        $checked = $unavailable = $unchanged = 0;

        $query->each(function (User $user) use ($telegram, &$checked, &$unavailable, &$unchanged): void {
            $response = $telegram->getChat($user->telegram_id); $checked++;
            if ($response === null) { $unchanged++; return; }

            $description = strtolower((string) ($response['description'] ?? ''));
            $chat = $response['result'] ?? [];
            $deleted = ($response['ok'] ?? false) && strtolower((string) ($chat['first_name'] ?? '')) === 'deleted account';
            $inaccessible = !($response['ok'] ?? false) && (str_contains($description, 'bot was blocked by the user') || str_contains($description, 'user is deactivated') || str_contains($description, 'chat not found'));

            if ($deleted || str_contains($description, 'user is deactivated')) $status = 'deleted';
            elseif ($inaccessible) $status = 'blocked';
            elseif ($response['ok'] ?? false) {
                // getChat succeeding does not prove the user has not blocked the bot.
                // Preserve webhook-derived blocked/deleted states and only record the check.
                $user->update(['bot_access_checked_at' => now()]);
                $unchanged++;
                return;
            } else { $unchanged++; return; }

            $user->update(['bot_access_status' => $status, 'bot_access_checked_at' => now()]);
            if (in_array($status, ['blocked', 'deleted'], true)) $unavailable++;
        });

        $this->info("Checked {$checked} users; {$unavailable} unavailable; {$unchanged} inconclusive.");
        return self::SUCCESS;
    }
}
