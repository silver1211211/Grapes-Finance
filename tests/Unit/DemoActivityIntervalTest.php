<?php

namespace Tests\Unit;

use App\Services\DemoActivityService;
use App\Services\SettingsService;
use App\Services\TelegramService;
use PHPUnit\Framework\TestCase;

class DemoActivityIntervalTest extends TestCase
{
    public function test_decimal_minutes_are_rounded_to_whole_seconds(): void
    {
        $service = new DemoActivityService(
            $this->createMock(TelegramService::class),
            $this->createMock(SettingsService::class),
        );

        $this->assertSame(108, $service->intervalSeconds('minutes', 1.8));
        $this->assertSame(93, $service->intervalSeconds('minutes', 1.55));
        $this->assertSame(93, $service->intervalSeconds('minutes', 1.555));
        $this->assertSame(94, $service->intervalSeconds('minutes', 1.565));
    }
}
