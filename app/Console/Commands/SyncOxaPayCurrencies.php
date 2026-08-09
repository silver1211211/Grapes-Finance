<?php

namespace App\Console\Commands;

use App\Services\OxaPayService;
use Illuminate\Console\Command;

class SyncOxaPayCurrencies extends Command
{
    protected $signature   = 'oxapay:sync-currencies';
    protected $description = 'Fetch and cache supported deposit currencies from the OxaPay API';

    public function handle(OxaPayService $oxaPay): int
    {
        $this->info('Fetching currencies from OxaPay...');

        $symbols = $oxaPay->getActiveCurrencySymbols(fresh: true);

        if (empty($symbols)) {
            $this->error('Failed to fetch currencies. OxaPay returned an empty list or is unreachable.');
            $this->line('Check storage/logs/laravel.log for details.');
            return self::FAILURE;
        }

        $this->info('Synced ' . count($symbols) . ' active currencies:');
        $this->line(implode(', ', $symbols));

        $preferred = ['TRX', 'BTC', 'DOGE', 'LTC', 'DASH', 'BCH', 'XRP', 'BNB', 'TON', 'RVN', 'ZEC', 'USDT', 'ETH', 'POL', 'SHIB', 'SOL', 'XMR'];
        $visible   = array_filter($preferred, fn($c) => in_array($c, $symbols));
        $hidden    = array_diff($preferred, $visible);

        $this->newLine();
        $this->info('Deposit menu will show: ' . implode(', ', $visible));

        if (!empty($hidden)) {
            $this->warn('Hidden (not in OxaPay): ' . implode(', ', $hidden));
        }

        return self::SUCCESS;
    }
}
