<?php

namespace Tests\Feature;

use App\Models\BlockchainScanState;
use App\Services\TronBlockScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TronBlockScannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_checkpoints_each_block_without_storing_transactions(): void
    {
        config(['tron_monitor.provider_url' => 'https://tron.test', 'tron_monitor.start_block' => 100]);

        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/wallet/getnowblock')) {
                return Http::response(['block_header' => ['raw_data' => ['number' => 101]]]);
            }

            $number = (int) $request->data()['num'];
            return Http::response([
                'blockID' => "hash-{$number}",
                'block_header' => ['raw_data' => ['number' => $number]],
                'transactions' => [['txID' => "tx-{$number}"]],
            ]);
        });

        $this->assertSame(2, app(TronBlockScanner::class)->scanAvailableBlocks());

        $state = BlockchainScanState::query()->where('chain', 'tron-mainnet')->firstOrFail();
        $this->assertSame(101, $state->last_processed_block);
        $this->assertSame('hash-101', $state->last_processed_block_hash);
        $this->assertDatabaseCount('blockchain_scan_states', 1);
    }

    public function test_it_resumes_after_the_saved_checkpoint(): void
    {
        BlockchainScanState::query()->create(['chain' => 'tron-mainnet', 'last_processed_block' => 200]);
        config(['tron_monitor.provider_url' => 'https://tron.test']);

        Http::fake([
            '*/wallet/getnowblock' => Http::response(['block_header' => ['raw_data' => ['number' => 201]]]),
            '*/wallet/getblockbynum' => Http::response(['blockID' => 'hash-201', 'block_header' => ['raw_data' => ['number' => 201]]]),
        ]);

        $this->assertSame(1, app(TronBlockScanner::class)->scanAvailableBlocks());
        $this->assertSame(201, BlockchainScanState::query()->value('last_processed_block'));
    }
}
