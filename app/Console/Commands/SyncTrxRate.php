<?php

namespace App\Console\Commands;

use App\Services\SettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncTrxRate extends Command
{
    protected $signature   = 'trx:sync-rate {--force : Bypass the 1-minute cooldown (used by Sync Now button)}';
    protected $description = 'Fetch live TRX/USDT rate and store it in settings.';

    public function handle(SettingsService $settings): int
    {
        $forced      = (bool) $this->option('force');
        $currentRate = (float) $settings->get('trx_usd_rate', 0);
        $lastSyncedAt = $settings->get('trx_usd_rate_synced_at', null);

        Log::info('[trx-rate] sync started', [
            'forced'         => $forced,
            'current_rate'   => $currentRate,
            'last_synced_at' => $lastSyncedAt,
        ]);

        $this->line('[trx-rate] Current rate   : ' . ($currentRate > 0 ? $currentRate : 'none'));
        $this->line('[trx-rate] Last synced at : ' . ($lastSyncedAt ?? 'never'));

        // Cooldown: skip if synced less than 1 minute ago and not forced
        if (!$forced && $lastSyncedAt) {
            $age = (int) \Carbon\Carbon::parse($lastSyncedAt)->diffInSeconds(now());
            if ($age < 60) {
                $this->line("[trx-rate] Skipped — last sync was {$age}s ago (cooldown: 60s). Use --force to override.");
                Log::debug("[trx-rate] skipped — last sync {$age}s ago");
                return Command::SUCCESS;
            }
        }

        // Try Binance's market-data-only endpoint first, then its main API and CoinGecko.
        $rate   = 0.0;
        $source = '';

        $rate = $this->safeFetch('Binance', fn () => $this->fetchBinance());
        if ($rate > 0) {
            $source = 'binance';
        } else {
            $this->warn('[trx-rate] Binance failed, trying CoinGecko...');
            $rate = $this->safeFetch('CoinGecko', fn () => $this->fetchCoinGecko());
            if ($rate > 0) {
                $source = 'coingecko';
            }
        }

        if ($rate <= 0) {
            $msg = 'Both providers returned an invalid rate. Rate not updated.';
            $this->warn("[trx-rate] {$msg}");
            Log::warning("[trx-rate] {$msg}", ['current_rate' => $currentRate]);
            return Command::FAILURE;
        }

        $settings->set('trx_usd_rate', (string) $rate);
        $settings->set('trx_usd_rate_synced_at', now()->toDateTimeString());
        $settings->set('trx_usd_rate_source', $source);

        $this->info("[trx-rate] Updated: {$rate} USDT/TRX (source: {$source})");
        Log::info('[trx-rate] rate updated', [
            'new_rate' => $rate,
            'source'   => $source,
            'forced'   => $forced,
        ]);

        return Command::SUCCESS;
    }

    private function safeFetch(string $provider, callable $fetch): float
    {
        try {
            $rate = (float) $fetch();
            Log::debug("[trx-rate] {$provider} returned: {$rate}");
            return $rate;
        } catch (\Throwable $e) {
            Log::warning("[trx-rate] {$provider} failed: " . $e->getMessage());
            return 0;
        }
    }

    private function fetchBinance(): float
    {
        try {
            $response = Http::timeout(10)->get('https://data-api.binance.vision/api/v3/ticker/price', [
                'symbol' => 'TRXUSDT',
            ]);

            $rate = (float) ($response->json()['price'] ?? 0);
            if ($response->successful() && $rate > 0) return $rate;
        } catch (\Throwable $e) {
            Log::debug('[trx-rate] Binance market-data endpoint unavailable: ' . $e->getMessage());
        }

        $response = Http::timeout(10)->get('https://api.binance.com/api/v3/ticker/price', [
            'symbol' => 'TRXUSDT',
        ]);

        return (float) ($response->json()['price'] ?? 0);
    }

    private function fetchCoinGecko(): float
    {
        $response = Http::timeout(10)->get('https://api.coingecko.com/api/v3/simple/price', [
            'ids'           => 'tron',
            'vs_currencies' => 'usd',
        ]);

        return (float) ($response->json()['tron']['usd'] ?? 0);
    }
}
