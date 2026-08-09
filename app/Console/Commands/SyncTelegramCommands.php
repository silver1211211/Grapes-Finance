<?php

namespace App\Console\Commands;

use App\Services\TelegramService;
use Illuminate\Console\Command;

class SyncTelegramCommands extends Command
{
    protected $signature = 'telegram:sync-commands';

    protected $description = 'Register the Grapes Finance Telegram command menus';

    public function handle(TelegramService $telegram): int
    {
        $commands = [
            ['command' => 'start', 'description' => 'Open the Grapes Finance main menu'],
            ['command' => 'deposit', 'description' => 'Make a deposit or redeposit'],
            ['command' => 'balance', 'description' => 'View your account balance'],
            ['command' => 'reinvest', 'description' => 'Reinvest your available balance'],
            ['command' => 'dailyquests', 'description' => 'View daily quests and rewards'],
            ['command' => 'supportchat', 'description' => 'Contact support'],
            ['command' => 'premium', 'description' => 'View Premium Membership'],
            ['command' => 'piggybank', 'description' => 'Open your Piggy Bank'],
            ['command' => 'luckydraw', 'description' => 'Open the FREE Lucky Draw'],
            ['command' => 'lucky_draw', 'description' => 'Open the FREE Lucky Draw'],
            ['command' => 'mytickets', 'description' => 'View your Lucky Draw tickets'],
            ['command' => 'luckydraw_howtoplay', 'description' => 'Learn how the Lucky Draw works'],
            ['command' => 'investment_history', 'description' => 'View your investment history'],
            ['command' => 'withdrawal_history', 'description' => 'View your withdrawal history'],
            ['command' => 'transaction_history', 'description' => 'View your transaction history'],
            ['command' => 'getredpackets', 'description' => 'Claim available red packets'],
            ['command' => 'sendredpackets', 'description' => 'Create and send red packets'],
            ['command' => 'promotion', 'description' => 'View the current deposit promotion'],
            ['command' => 'vault', 'description' => 'Open your TRX Vault'],
            ['command' => 'referral', 'description' => 'View your referral information'],
            ['command' => 'invite', 'description' => 'Get your referral link'],
            ['command' => 'tips', 'description' => 'View investment tips'],
            ['command' => 'boost', 'description' => 'Boost active investments'],
            ['command' => 'validate', 'description' => 'Validate your account status'],
        ];

        $default = $telegram->setMyCommands($commands);
        if (!($default['ok'] ?? false)) {
            $this->error('Unable to register the user command menu.');
            return self::FAILURE;
        }

        $adminId = (string) config('treasury.telegram_admin_id');
        if ($adminId !== '') {
            $adminCommands = array_merge($commands, [
                ['command' => 'treasury', 'description' => 'View the protected treasury balance'],
                ['command' => 'admin', 'description' => 'Open withdrawal administration'],
                ['command' => 'reply', 'description' => 'Reply to a support request'],
            ]);
            $admin = $telegram->setMyCommands($adminCommands, ['type' => 'chat', 'chat_id' => $adminId]);
            if (!($admin['ok'] ?? false)) {
                $this->error('User commands registered, but the admin command menu failed.');
                return self::FAILURE;
            }
        }

        $registeredUserCommands = array_column($telegram->getMyCommands()['result'] ?? [], 'command');
        foreach (['deposit', 'balance'] as $required) {
            if (!in_array($required, $registeredUserCommands, true)) {
                $this->error("Telegram did not return the required /{$required} command.");
                return self::FAILURE;
            }
        }

        if ($adminId !== '') {
            $registeredAdminCommands = array_column(
                $telegram->getMyCommands(['type' => 'chat', 'chat_id' => $adminId])['result'] ?? [],
                'command'
            );
            foreach (['balance', 'treasury', 'admin'] as $required) {
                if (!in_array($required, $registeredAdminCommands, true)) {
                    $this->error("Telegram did not return the required admin /{$required} command.");
                    return self::FAILURE;
                }
            }
        }

        $this->info('Telegram command menus registered successfully.');
        return self::SUCCESS;
    }
}
