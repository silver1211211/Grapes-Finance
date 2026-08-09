<?php

namespace Tests\Unit;

use App\Services\BotService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class WithdrawalLimitMessageTest extends TestCase
{
    public function test_returning_user_exhausted_message_explains_the_used_limit(): void
    {
        $reflection = new ReflectionClass(BotService::class);
        $bot = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('buildExhaustedWithdrawalLimitMessage');

        $message = $method->invoke($bot, [
            'total_withdrawal_limit' => 10,
            'total_withdrawn' => 10,
            'remaining_withdrawal_limit' => 0,
        ], ['affiliate_boost_required' => 100]);

        $this->assertStringContainsString('Withdrawal Limit Exhausted', $message);
        $this->assertStringContainsString('Limit already used:</b> 10.00 TRX', $message);
        $this->assertStringContainsString('Remaining limit:</b> 0.00 TRX', $message);
        $this->assertStringContainsString('/deposit', $message);
        $this->assertStringNotContainsString('To activate the withdrawal feature', $message);
    }
}
