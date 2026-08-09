<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Withdrawal;
use App\Services\NotificationService;
use App\Services\SettingsService;
use App\Services\TelegramService;
use App\Services\TransactionService;
use App\Services\WithdrawalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\TestCase;

class WithdrawalSuccessNotificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('telegram_id')->unique();
            $table->timestamps();
        });

        Schema::create('withdrawals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('telegram_id');
            $table->decimal('amount', 20, 8);
            $table->decimal('fee', 20, 8);
            $table->decimal('total_deducted', 20, 8);
            $table->decimal('net_amount', 20, 8)->nullable();
            $table->string('wallet_address');
            $table->string('status');
            $table->string('reference')->unique();
            $table->string('txid')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->boolean('notification_sent')->default(false);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('withdrawals');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_it_sends_the_exact_formatted_message_once_only_after_confirmation(): void
    {
        $user = User::create(['telegram_id' => '123456789']);
        $withdrawal = Withdrawal::create([
            'user_id' => $user->id,
            'telegram_id' => $user->telegram_id,
            'amount' => '125.50000000',
            'fee' => '2.50000000',
            'total_deducted' => '125.50000000',
            'net_amount' => '123.00000000',
            'wallet_address' => 'TExampleWalletAddress123',
            'status' => 'broadcasted',
            'reference' => 'WD-2026-00042',
            'txid' => 'abc123confirmedtxid',
        ]);

        $telegram = $this->createMock(TelegramService::class);
        $telegram->expects($this->once())
            ->method('sendMessage')
            ->with('123456789', $this->expectedTelegramMessage())
            ->willReturn(['ok' => true, 'result' => ['message_id' => 88]]);

        $service = $this->service($telegram);

        // A TXID can exist while the transaction is only broadcasted. No success
        // message may be sent until the chain confirmation has been recorded.
        $service->notifyUserWithdrawalApproved($withdrawal);
        $this->assertFalse($withdrawal->fresh()->notification_sent);

        $withdrawal->update([
            'status' => 'approved',
            'confirmed_at' => now(),
        ]);

        $service->notifyUserWithdrawalApproved($withdrawal->fresh());
        $service->notifyUserWithdrawalApproved($withdrawal->fresh());

        $this->assertTrue($withdrawal->fresh()->notification_sent);
        $this->assertSame(
            "✅ Withdrawal Successful\n\n" .
            "Received: 123 TRX  |  Fee: 2.5 TRX\n" .
            "Deducted: 125.5 TRX  |  Status: Confirmed\n\n" .
            "Wallet: TExampleWalletAddress123\n" .
            "Reference: WD-2026-00042\n" .
            "TXID: abc123confirmedtxid",
            strip_tags($this->expectedTelegramMessage()),
        );
    }

    private function expectedTelegramMessage(): string
    {
        return "✅ <b><u>Withdrawal Successful</u></b>\n\n" .
            "<b>Received:</b> 123 TRX  |  <b>Fee:</b> 2.5 TRX\n" .
            "<b>Deducted:</b> 125.5 TRX  |  <b>Status:</b> Confirmed\n\n" .
            "<b>Wallet:</b> <u><code>TExampleWalletAddress123</code></u>\n" .
            "<b>Reference:</b> <code>WD-2026-00042</code>\n" .
            "<b>TXID:</b> <code>abc123confirmedtxid</code>";
    }

    private function service(TelegramService&MockObject $telegram): WithdrawalService
    {
        return new WithdrawalService(
            $telegram,
            $this->createMock(TransactionService::class),
            $this->createMock(SettingsService::class),
            $this->createMock(NotificationService::class),
        );
    }
}
