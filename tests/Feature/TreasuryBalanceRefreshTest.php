<?php

namespace Tests\Feature;

use App\Services\TreasuryService;
use App\Services\TronSignerClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class TreasuryBalanceRefreshTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('treasury_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('network');
            $table->string('address');
            $table->unsignedBigInteger('balance_sun')->nullable();
            $table->boolean('signer_healthy')->default(false);
            $table->timestamp('refreshed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('safe_error', 500)->nullable();
            $table->timestamps();
        });

        config([
            'treasury.address' => 'TF2CdyacAfruQLfx5z1voTTKxEfT92Qg1u',
            'treasury.network' => 'mainnet',
            'treasury.provider_url' => 'https://api.trongrid.test',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('treasury_snapshots');
        parent::tearDown();
    }

    public function test_it_refreshes_balance_read_only_when_the_signer_is_unavailable(): void
    {
        $signer = $this->createMock(TronSignerClient::class);
        $signer->method('health')->willThrowException(new RuntimeException('Signer unavailable'));

        Http::fake([
            'api.trongrid.test/v1/accounts/*' => Http::response([
                'data' => [['balance' => 12345678]],
            ]),
        ]);

        $snapshot = (new TreasuryService($signer))->refresh();

        $this->assertSame(12345678, $snapshot->balance_sun);
        $this->assertFalse($snapshot->signer_healthy);
        $this->assertNotNull($snapshot->refreshed_at);
        Http::assertSentCount(1);
    }
}
