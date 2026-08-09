<?php

namespace Tests\Unit;

use App\Services\DemoActivityService;
use App\Services\SettingsService;
use App\Services\TelegramService;
use PHPUnit\Framework\TestCase;

class DemoActivityAmountRegulationTest extends TestCase
{
    private DemoActivityService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DemoActivityService(
            $this->createMock(TelegramService::class),
            $this->createMock(SettingsService::class),
        );
    }

    public function test_normal_amounts_obey_soft_caps_admin_limits_and_global_gap(): void
    {
        $last = 35.50;
        foreach (['deposit' => 99.99, 'reinvest' => 199.99, 'withdrawal' => 499.99] as $type => $cap) {
            $amount = $this->service->generateRegulatedAmount($type, 10, 1_000_000, $last, false);
            $this->assertLessThanOrEqual($cap, $amount);
            $this->assertGreaterThanOrEqual(50, abs($amount - $last));
            $last = $amount;
        }
    }

    public function test_spike_can_exceed_soft_cap_but_never_admin_maximum(): void
    {
        $amount = $this->service->generateRegulatedAmount('deposit', 20, 150, 20, true);
        $this->assertGreaterThanOrEqual(100, $amount);
        $this->assertLessThanOrEqual(150, $amount);
        $this->assertGreaterThanOrEqual(50, abs($amount - 20));
    }

    public function test_admin_maximum_is_never_exceeded_when_spike_is_requested(): void
    {
        $amount = $this->service->generateRegulatedAmount('deposit', 10, 80, null, true);
        $this->assertGreaterThanOrEqual(10, $amount);
        $this->assertLessThanOrEqual(80, $amount);
    }
}
