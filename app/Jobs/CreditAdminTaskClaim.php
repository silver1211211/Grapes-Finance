<?php

namespace App\Jobs;

use App\Models\AdminRedPacketTask;
use App\Models\User;
use App\Services\RedPacketService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CreditAdminTaskClaim implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 10;

    public function __construct(
        public readonly int $taskId,
        public readonly int $userId,
    ) {}

    public function handle(RedPacketService $redPacketService, TelegramService $telegram): void
    {
        $task = AdminRedPacketTask::find($this->taskId);
        $user = User::find($this->userId);

        if (!$task || !$user) {
            Log::warning("CreditAdminTaskClaim: task {$this->taskId} or user {$this->userId} not found — skipping.");
            return;
        }

        $result = $redPacketService->claimAdminTask($user, $task);

        if (!$result['success']) {
            // already_claimed or task_not_active — silent, not a failure
            Log::info("CreditAdminTaskClaim: skipped for user {$this->userId} on task {$this->taskId} — {$result['message']}");
            return;
        }

        $amount  = number_format((float) $result['amount'], 8, '.', '');
        $balance = number_format((float) $user->fresh()->balance, 4, '.', '');
        $title   = $task->title ? htmlspecialchars($task->title, ENT_XML1) : 'Admin Reward Pool';

        try {
            $telegram->sendMessage(
                (int) $user->telegram_id,
                "🧧 <b>Red Packet Reward Claimed</b>\n\n" .
                "You have successfully claimed a Red Packet reward from <b>{$title}</b>.\n\n" .
                "💰 <b>Reward Received:</b> +{$amount} TRX\n" .
                "📊 <b>New Balance:</b> {$balance} TRX\n\n" .
                "✅ The reward has been added to your account balance."
            );
        } catch (\Throwable $e) {
            Log::warning("CreditAdminTaskClaim: Telegram notify failed for user {$this->userId} — " . $e->getMessage());
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('CreditAdminTaskClaim job permanently failed', [
            'task_id' => $this->taskId,
            'user_id' => $this->userId,
            'error'   => $exception->getMessage(),
        ]);
    }
}
