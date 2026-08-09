<?php

namespace App\Jobs;

use App\Models\Investment;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendInvestmentChannelNotificationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;
    public array $backoff = [30, 120, 300];

    public function __construct(public int $investmentId, public string $kind) {}

    public function handle(NotificationService $notifications): void
    {
        $investment = Investment::with('user')->find($this->investmentId);
        if (!$investment || !$investment->user) return;

        if ($this->kind === 'deposit') {
            $notifications->sendDepositNotification($investment, $investment->user);
            $notifications->sendDepositAutoInvestNotification($investment, $investment->user);
            return;
        }

        $notifications->sendReinvestNotification($investment, $investment->user);
    }
}
