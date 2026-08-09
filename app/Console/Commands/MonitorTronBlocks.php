<?php

namespace App\Console\Commands;

use App\Services\TronBlockScanner;
use Illuminate\Console\Command;

class MonitorTronBlocks extends Command
{
    protected $signature = 'tron:monitor-blocks {--once : Poll and process available blocks once, then exit}';
    protected $description = 'Continuously follow TRON blocks and persist the scanner checkpoint';

    public function handle(TronBlockScanner $scanner): int
    {
        do {
            try {
                $processed = $scanner->scanAvailableBlocks();
                if ($this->option('once')) {
                    $this->info("TRON monitor healthy; processed {$processed} block(s).");
                }
                $sleep = (int) config('tron_monitor.poll_seconds');
            } catch (\Throwable $exception) {
                $scanner->recordFailure($exception);
                report($exception);
                $this->error('TRON monitor poll failed: '.$exception->getMessage());
                $sleep = (int) config('tron_monitor.retry_seconds');

                if ($this->option('once')) {
                    return self::FAILURE;
                }
            }

            if (!$this->option('once')) {
                sleep($sleep);
            }
        } while (!$this->option('once'));

        return self::SUCCESS;
    }
}
