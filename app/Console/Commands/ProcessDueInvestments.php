<?php

namespace App\Console\Commands;

use App\Models\Investment;
use App\Services\InvestmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessDueInvestments extends Command
{
    protected $signature = 'investments:process-due';
    protected $description = 'Process all due pending investments and credit returns.';

    public function handle(InvestmentService $investmentService): int
    {
        $this->info('Processing due investments...');

        $processed = 0;
        $failed = 0;

        Investment::where('status', 'pending')
            ->where('due_at', '<=', now())
            ->chunkById(500, function ($investments) use (&$processed, &$failed, $investmentService) {
                foreach ($investments as $investment) {
                    try {
                        $result = $investmentService->processDueInvestment($investment);
                        if ($result) {
                            $processed++;
                        }
                    } catch (\Throwable $e) {
                        $failed++;
                        Log::error("Failed to process investment #{$investment->id}: " . $e->getMessage());
                    }
                }
            });

        $this->info("Done. Processed: {$processed}, Failed: {$failed}");
        Log::info("investments:process-due — Processed: {$processed}, Failed: {$failed}");

        return Command::SUCCESS;
    }
}
