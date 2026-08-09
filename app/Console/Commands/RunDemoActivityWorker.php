<?php

namespace App\Console\Commands;

use App\Services\DemoActivityService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RunDemoActivityWorker extends Command
{
    protected $signature = 'demo-activity:work {--sleep=1 : Seconds between schedule checks}';
    protected $description = 'Continuously process demo activity using second-accurate intervals.';

    public function handle(DemoActivityService $demoActivity): int
    {
        $sleep = max(1, (int) $this->option('sleep'));
        $this->info("Demo activity worker started; checking every {$sleep} second(s).");

        while (true) {
            try {
                if ($demoActivity->canSendNow()['can']) {
                    $demoActivity->sendDueAuto();
                }
            } catch (\Throwable $e) {
                Log::error('[demo-activity-worker] cycle failed', [
                    'error' => $e->getMessage(),
                    'class' => $e::class,
                ]);
            }

            sleep($sleep);
        }
    }
}
