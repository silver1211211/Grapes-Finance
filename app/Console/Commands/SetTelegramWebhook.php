<?php

namespace App\Console\Commands;

use App\Services\TelegramService;
use Illuminate\Console\Command;

class SetTelegramWebhook extends Command
{
    protected $signature = 'telegram:set-webhook {--delete : Delete webhook instead of setting it}';
    protected $description = 'Set or delete the Telegram bot webhook.';

    public function handle(TelegramService $telegram): int
    {
        if ($this->option('delete')) {
            $result = $telegram->deleteWebhook();
            $this->info('Webhook deleted: ' . json_encode($result));
            return Command::SUCCESS;
        }

        $url = config('app.url') . '/webhook/telegram';
        $secret = config('telegram.webhook_secret');

        $result = $telegram->setWebhook($url, $secret);

        if ($result && $result['ok'] ?? false) {
            $this->info("✅ Webhook set to: {$url}");
        } else {
            $this->error('❌ Failed to set webhook: ' . json_encode($result));
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
