<?php

namespace App\Services;

use App\Models\BlockchainScanState;
use App\Models\DemoBlockchainTransfer;
use App\Support\TronAddress;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TronBlockScanner
{
    private const CHAIN = 'tron-mainnet';
    private const MAX_UNCONSUMED_DEMO_TRANSFERS = 200;

    public function __construct(private SettingsService $settings) {}

    public function scanAvailableBlocks(): int
    {
        $state = BlockchainScanState::query()->firstOrCreate(['chain' => self::CHAIN]);
        $head = $this->latestBlockNumber();

        $state->forceFill([
            'latest_known_block' => $head,
            'last_polled_at' => now(),
            'last_error' => null,
        ])->save();

        if ($state->last_processed_block === null) {
            $configuredStart = config('tron_monitor.start_block');
            $firstBlock = is_numeric($configuredStart) ? max(0, (int) $configuredStart) : $head;
            $state->forceFill(['last_processed_block' => max(0, $firstBlock - 1)])->save();
        }

        $processed = 0;
        for ($number = (int) $state->last_processed_block + 1; $number <= $head; $number++) {
            $block = $this->blockByNumber($number);
            $actualNumber = data_get($block, 'block_header.raw_data.number');

            if ((int) $actualNumber !== $number) {
                throw new RuntimeException("TRON provider returned the wrong block for {$number}.");
            }

            $this->captureRelevantDemoTransfers($block, $number);
            $state->forceFill([
                'last_processed_block' => $number,
                'last_processed_block_hash' => $block['blockID'] ?? null,
                'last_processed_at' => now(),
                'last_error' => null,
            ])->save();
            $processed++;
        }

        return $processed;
    }

    private function captureRelevantDemoTransfers(array $block, int $blockNumber): void
    {
        DemoBlockchainTransfer::query()
            ->whereNull('consumed_at')
            ->where(function ($query) {
                $query->whereNull('block_timestamp')
                    ->orWhere('block_timestamp', '<', now()->subSeconds(10));
            })
            ->delete();

        $remaining = self::MAX_UNCONSUMED_DEMO_TRANSFERS
            - DemoBlockchainTransfer::query()->whereNull('consumed_at')->count();
        if ($remaining <= 0) return;

        $ranges = [
            [(float) $this->settings->get('fake_deposit_min_amount', 10), (float) $this->settings->get('fake_deposit_max_amount', 1000)],
            [(float) $this->settings->get('fake_withdrawal_min_amount', 10), (float) $this->settings->get('fake_withdrawal_max_amount', 1000)],
        ];

        foreach ($this->extractNativeTrxTransfers($block, $blockNumber) as $transfer) {
            $matches = collect($ranges)->contains(fn (array $range) => $transfer['amount'] >= $range[0] && $transfer['amount'] <= $range[1]);
            if (!$matches) continue;

            DemoBlockchainTransfer::query()->firstOrCreate(['txid' => $transfer['txid']], $transfer);
            if (--$remaining <= 0) break;
        }
    }

    public function extractNativeTrxTransfers(array $block, int $blockNumber): array
    {
        $transfers = [];
        $blockTimestampMs = data_get($block, 'block_header.raw_data.timestamp');
        if (!is_numeric($blockTimestampMs)) return [];
        $blockTimestamp = \Illuminate\Support\Carbon::createFromTimestampMs((int) $blockTimestampMs);
        foreach (($block['transactions'] ?? []) as $transaction) {
            if (data_get($transaction, 'ret.0.contractRet') !== 'SUCCESS') continue;
            $contract = data_get($transaction, 'raw_data.contract.0');
            if (($contract['type'] ?? null) !== 'TransferContract') continue;

            $value = data_get($contract, 'parameter.value', []);
            $sun = $value['amount'] ?? null;
            $txid = $transaction['txID'] ?? null;
            if (!is_numeric($sun) || (int) $sun <= 0 || !is_string($txid) || !preg_match('/^[0-9a-fA-F]{64}$/', $txid)) continue;

            $from = TronAddress::fromHex($value['owner_address'] ?? null);
            $to = TronAddress::fromHex($value['to_address'] ?? null);
            if (!$from || !$to) continue;

            $transfers[] = [
                'txid' => strtolower($txid),
                'block_number' => $blockNumber,
                // Only the block timestamp is authoritative. A transaction's own
                // raw_data.timestamp is signer-supplied and may be stale or future-dated.
                'block_timestamp' => $blockTimestamp,
                'amount' => round(((int) $sun) / 1_000_000, 6),
                'from_address' => $from,
                'to_address' => $to,
            ];
        }

        return $transfers;
    }

    public function recordFailure(\Throwable $exception): void
    {
        BlockchainScanState::query()->updateOrCreate(
            ['chain' => self::CHAIN],
            ['last_error' => mb_substr($exception->getMessage(), 0, 2000), 'last_polled_at' => now()],
        );
    }

    private function latestBlockNumber(): int
    {
        $block = $this->request()->post('/wallet/getnowblock')->throw()->json();
        $number = data_get($block, 'block_header.raw_data.number');

        if (!is_numeric($number)) {
            throw new RuntimeException('TRON provider response did not contain the latest block number.');
        }

        return (int) $number;
    }

    private function blockByNumber(int $number): array
    {
        $block = $this->request()->post('/wallet/getblockbynum', ['num' => $number])->throw()->json();

        if (!is_array($block) || $block === []) {
            throw new RuntimeException("TRON block {$number} was unavailable.");
        }

        return $block;
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl((string) config('tron_monitor.provider_url'))
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('tron_monitor.request_timeout'));

        $apiKey = config('tron_monitor.api_key');

        return $apiKey ? $request->withHeaders(['TRON-PRO-API-KEY' => $apiKey]) : $request;
    }
}
