<?php

namespace Tests\Unit;

use App\Services\OxaPayService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class OxaPayRateConversionTest extends TestCase
{
    public function test_usdt_conversion_uses_shared_trx_rate(): void
    {
        $settings = Mockery::mock(SettingsService::class);
        $settings->shouldReceive('get')->with('trx_usd_rate', 0)->andReturn(0.25);
        $service = new OxaPayService($settings);

        $this->assertSame(40.0, $service->convertReceivedToTrx(10, 'USDT'));
        Http::assertNothingSent();
    }

    public function test_bnb_conversion_uses_shared_trx_rate_and_live_coin_price(): void
    {
        Http::fake([
            'api.coingecko.com/*' => Http::response(['binancecoin' => ['usd' => 500]], 200),
        ]);

        $settings = Mockery::mock(SettingsService::class);
        $settings->shouldReceive('get')->with('trx_usd_rate', 0)->andReturn(0.25);
        $service = new OxaPayService($settings);

        $this->assertSame(20.0, $service->convertReceivedToTrx(0.01, 'BNB'));
        Http::assertSentCount(1);
    }
}
