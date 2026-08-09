<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\InvestmentService;
use ReflectionMethod;
use Tests\TestCase;

class ReinvestmentPromotionalPointsTest extends TestCase
{
    public function test_available_reinvestment_balance_combines_both_ledgers(): void
    {
        $user = new User([
            'balance' => '61.40159783',
            'promotional_points' => '2.98234936',
        ]);

        $method = new ReflectionMethod(InvestmentService::class, 'availableReinvestmentBalance');
        $available = $method->invoke(app(InvestmentService::class), $user);

        $this->assertSame(64.38394719, $available);
    }

    public function test_reinvestment_consumes_promotional_points_before_withdrawable_balance(): void
    {
        $method = new ReflectionMethod(InvestmentService::class, 'allocateReinvestmentFunds');
        $allocation = $method->invoke(app(InvestmentService::class), 61.40159783, 2.98234936, 32.1919736);

        $this->assertSame(2.98234936, $allocation['promotional_points_used']);
        $this->assertSame(29.20962424, $allocation['withdrawable_used']);
    }

    public function test_promotional_only_reinvestment_does_not_reduce_withdrawable_balance(): void
    {
        $method = new ReflectionMethod(InvestmentService::class, 'allocateReinvestmentFunds');
        $allocation = $method->invoke(app(InvestmentService::class), 61.40159783, 2.98234936, 2.5);

        $this->assertSame(2.5, $allocation['promotional_points_used']);
        $this->assertSame(0.0, $allocation['withdrawable_used']);
    }
}
