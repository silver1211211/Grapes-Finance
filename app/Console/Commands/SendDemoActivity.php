<?php

namespace App\Console\Commands;

use App\Models\DemoFakeUser;
use App\Services\DemoActivityService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SendDemoActivity extends Command
{
    protected $signature = 'demo-activity:send';
    protected $description = 'Send a scheduled fake/demo activity post to the notification channel.';

    public function handle(DemoActivityService $demoActivity): int
    {
        $now = now();

        $this->line('');
        $this->line('================================================');
        $this->info('  demo-activity:send');
        $this->line('================================================');
        $this->line('  Time     : ' . $now->format('Y-m-d H:i:s') . ' (' . $now->timezoneName . ')');

        Log::info('[demo-activity] command triggered at ' . $now->toIso8601String());

        // ── Master checks ─────────────────────────────────────────────────
        $cfg      = $demoActivity->getSettings();
        $channel  = $demoActivity->getChannel();
        $fakeCnt  = DemoFakeUser::count();

        $this->line('');
        $this->line('  --- Master state ---');
        $this->line('  Demo activity : ' . strtoupper($cfg['enabled']));
        $this->line('  Channel       : ' . ($channel ?? '<not configured>'));
        $this->line('  Fake users    : ' . $fakeCnt);
        $this->line('  Deposit       : ' . strtoupper($cfg['deposit_enabled']));
        $this->line('  Withdrawal    : ' . strtoupper($cfg['withdrawal_enabled']));
        $this->line('  Reinvest      : ' . strtoupper($cfg['reinvest_enabled']));

        // ── Per-type schedule (always shown) ─────────────────────────────
        $this->line('');
        $this->line('  --- Per-type schedule ---');
        foreach (['deposit', 'withdrawal', 'reinvest'] as $type) {
            $state     = $demoActivity->getTypeScheduleState($type, $cfg);
            $gapLabel  = match ($state['interval_type']) {
                'hourly' => $state['interval_value'] . 'h',
                'daily'  => $state['interval_value'] . 'd',
                default  => $state['interval_value'] . 'min',
            };
            $lastLabel = $state['last_sent_at']
                ? $state['last_sent_at']->format('H:i:s') . ' (' . $state['last_sent_at']->diffForHumans() . ')'
                : 'never';
            $nextLabel = $state['next_send_at']
                ? $state['next_send_at']->format('H:i:s') . ($state['next_send_at']->isPast() ? ' [overdue]' : '')
                : 'now';
            $readyMark = $state['can'] ? '[READY]' : '[WAIT]  ' . $state['reason'];
            $this->line(sprintf(
                '  %-12s %-5s today=%d/%d  gap=%-6s last=%-28s next=%-18s %s',
                strtoupper($type) . ':',
                $state['enabled'] ? 'ON' : 'off',
                $state['sent_today'],
                $state['daily_limit'],
                $gapLabel,
                $lastLabel,
                $nextLabel,
                $readyMark,
            ));
        }

        $check = $demoActivity->canSendNow();

        if (!$check['can']) {
            $this->line('');
            $this->warn('  SKIPPED: ' . $check['reason']);
            $this->line('');
            Log::info('[demo-activity] skipped: ' . $check['reason']);
            return Command::SUCCESS;
        }

        // ── Send ──────────────────────────────────────────────────────────
        $this->line('');
        $this->line('  --- Sending ---');
        $results = $demoActivity->sendDueAuto();
        $sent    = 0;

        foreach ($results as $type => $result) {
            if ($result['success'] ?? false) {
                $sent++;
                $this->info('  [OK]  ' . $type . ': ' . $result['message']);
                Log::info("[demo-activity] sent {$type} successfully");
            } elseif ($result['skipped'] ?? false) {
                $this->line('  [--]  ' . $type . ': ' . $result['message']);
            } else {
                $this->warn('  [ERR] ' . $type . ': ' . $result['message']);
                Log::warning("[demo-activity] {$type} failed: " . $result['message']);
            }
        }

        if ($sent === 0) {
            $this->line('  (nothing sent this run)');
        }
        $this->line('');
        $this->line('  Total sent: ' . $sent);
        $this->line('');

        Log::info("[demo-activity] run complete — sent={$sent}");

        return Command::SUCCESS;
    }
}
