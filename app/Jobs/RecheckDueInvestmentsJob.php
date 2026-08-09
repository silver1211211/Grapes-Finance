<?php

namespace App\Jobs;

use App\Models\Investment;
use App\Services\InvestmentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RecheckDueInvestmentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 120;

    public function handle(InvestmentService $investmentService): void
    {
        Investment::where('status', 'pending')
            ->where('due_at', '<=', now())
            ->chunkById(500, function ($investments) use ($investmentService): void {
                foreach ($investments as $investment) {
                    try {
                        $investmentService->processDueInvestment($investment);
                    } catch (\Throwable $e) {
                        Log::error('[investment-recheck] settlement failed', [
                            'investment_id' => $investment->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }
}
