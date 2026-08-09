<?php

namespace App\Jobs;

use App\Models\RedPacketClaim;
use App\Models\User;
use App\Services\TelegramService;
use App\Services\TransactionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CreditRedPacketClaim implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 5;

    public function __construct(
        public int $claimId,
        public int $userId,
        public int $chatId,
    ) {}

    public function handle(TransactionService $transactionService, TelegramService $telegram): void
    {
        $claim = DB::transaction(function () use ($transactionService) {
            $claim = RedPacketClaim::lockForUpdate()->find($this->claimId);

            if (! $claim || $claim->status !== 'pending') {
                return null;
            }

            $user = User::lockForUpdate()->find($this->userId);
            if (! $user) {
                $claim->update(['status' => 'failed']);
                return null;
            }

            $reward = (float) $claim->reward_trx;

            $transactionService->createTransaction(
                $user,
                'red_packet_reward',
                $reward,
                "Red Packet reward – {$claim->redPacket->from_name}",
                "rp_claim_{$claim->id}"
            );

            $user->increment('balance', $reward);

            $claim->update([
                'status'      => 'credited',
                'credited_at' => now(),
            ]);

            return $claim;
        });

        if (! $claim) {
            return;
        }

        $reward    = number_format((float) $claim->reward_trx, 8, '.', '');
        $fromName  = htmlspecialchars($claim->redPacket->from_name ?? 'Unknown', ENT_XML1);

        $telegram->sendMessage(
            $this->chatId,
            "🧧 <b>Red Packet Reward Credited!</b>\n\n" .
            "✅ <b>{$reward} TRX</b> from {$fromName} has been added to your balance!\n\n" .
            "Use /balance to check your updated balance."
        );
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('CreditRedPacketClaim job failed', [
            'claim_id' => $this->claimId,
            'user_id'  => $this->userId,
            'error'    => $exception->getMessage(),
        ]);

        RedPacketClaim::where('id', $this->claimId)->update(['status' => 'failed']);
    }
}
