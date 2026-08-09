<?php

namespace App\Services;

use App\Models\DailyQuestProgress;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DailyQuestService
{
    /**
     * Individual quests reset every day at 00:00.
     * Keys must match exactly what is passed to track().
     */
    const INDIVIDUAL_QUESTS = [
        'invite_5_referrals'      => ['label' => 'Invite 5 new referrals',    'target' => 5],
        'daily_check_in'          => ['label' => 'Daily Check-In',             'target' => 1],
        'boost_1_investment'      => ['label' => 'Boost 1 Investment',         'target' => 1],
        'make_1_new_deposit'      => ['label' => 'Make 1 new Deposit',         'target' => 1],
        'send_red_packets_1_time' => ['label' => 'Send Red Packets 1 time',    'target' => 1],
        'claim_vault_1_time'      => ['label' => 'Claim Vault 1 time',         'target' => 1],
    ];

    /**
     * Global quests.
     * 'rolling' => true means progress accumulates across days (no daily reset).
     * Rolling quests use a fixed sentinel date '0001-01-01'.
     */
    const GLOBAL_QUESTS = [
        'join_2_global_events'     => ['label' => 'Join 2 new Global Events',  'target' => 2],
        'collect_5_red_packets'    => ['label' => 'Collect 5 Red Packets',     'target' => 5],
        'join_3_affiliated_bots'   => ['label' => 'Join 3 new Affiliated Bots','target' => 3],
        'get_10_times_daily_bonus' => ['label' => 'Get 10 times Daily Bonus',  'target' => 10, 'rolling' => true],
    ];

    // Sentinel date stored in DB for rolling (non-resetting) quests
    const ROLLING_DATE = '0001-01-01';

    public function __construct(private SettingsService $settings) {}

    public function rewardPerQuest(): float
    {
        return (float) $this->settings->get('daily_quest_reward_trx', '0.25');
    }

    public function today(): Carbon
    {
        return Carbon::today();
    }

    // ─── Quest definition helpers ─────────────────────────────────────────

    public function allQuests(): array
    {
        return self::INDIVIDUAL_QUESTS + self::GLOBAL_QUESTS;
    }

    public function getDefinition(string $questKey): ?array
    {
        return self::INDIVIDUAL_QUESTS[$questKey] ?? self::GLOBAL_QUESTS[$questKey] ?? null;
    }

    public function isRolling(string $questKey): bool
    {
        $def = $this->getDefinition($questKey);
        return ($def['rolling'] ?? false) === true;
    }

    public function questDate(string $questKey): string
    {
        return $this->isRolling($questKey) ? self::ROLLING_DATE : $this->today()->toDateString();
    }

    // ─── Idempotent tracking ──────────────────────────────────────────────

    /**
     * Track progress for a quest, optionally using an event reference for idempotency.
     *
     * When eventReference is provided:
     *   - If the same reference was already recorded, this call is a no-op.
     *   - Otherwise the reference is written to daily_quest_events first, then
     *     progress is incremented.
     *
     * For rolling quests (get_10_times_daily_bonus) the DB row uses the sentinel
     * date so progress survives daily resets.
     */
    public function track(
        User $user,
        string $questKey,
        int $amount = 1,
        ?string $eventReference = null,
        array $metadata = []
    ): void {
        $def = $this->getDefinition($questKey);
        if (!$def) {
            Log::warning("DailyQuestService::track — unknown quest key: {$questKey}");
            return;
        }

        $target  = $def['target'];
        $date    = $this->questDate($questKey);
        $reward  = $this->rewardPerQuest();

        // Idempotency guard via daily_quest_events
        if ($eventReference !== null) {
            try {
                $inserted = DB::table('daily_quest_events')->insertOrIgnore([
                    'user_id'         => $user->id,
                    'telegram_id'     => (string) $user->telegram_id,
                    'quest_key'       => $questKey,
                    'event_reference' => $eventReference,
                    'quest_date'      => $date,
                    'amount'          => $amount,
                    'metadata'        => $metadata ? json_encode($metadata) : null,
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);

                if ($inserted === 0) {
                    // Duplicate reference — already counted, skip
                    return;
                }
            } catch (\Throwable $e) {
                Log::error("DailyQuestService::track — failed to insert event: {$e->getMessage()}", [
                    'quest_key' => $questKey,
                    'ref'       => $eventReference,
                    'user_id'   => $user->id,
                ]);
                return;
            }
        }

        // Upsert progress row; cap at target; do not increment if already claimed
        DB::statement("
            INSERT INTO daily_quest_progress
                (user_id, telegram_id, quest_type, quest_date, progress, target, claimed, reward_amount, created_at, updated_at)
            VALUES (?, ?, ?, ?, LEAST(?, ?), ?, 0, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                progress      = IF(claimed = 0, LEAST(progress + VALUES(progress), target), progress),
                reward_amount = IF(claimed = 0, VALUES(reward_amount), reward_amount),
                updated_at    = NOW()
        ", [
            (string) $user->id,
            (string) $user->telegram_id,
            $questKey,
            $date,
            $amount, $target,   // initial progress = min(amount, target)
            $target,
            $reward,
        ]);
    }

    // ─── Legacy wrapper kept for any callers not yet migrated ────────────

    /**
     * @deprecated Use track() with an eventReference instead.
     */
    public function increment(User $user, string $questKey): void
    {
        $this->track($user, $questKey);
    }

    // ─── Check-In ────────────────────────────────────────────────────────

    /**
     * Returns true if check-in was newly recorded, false if already done today.
     */
    public function markCheckin(User $user): bool
    {
        if ($this->hasCheckedInToday($user)) {
            return false;
        }

        $ref = 'checkin_' . $user->id . '_' . $this->today()->toDateString();
        $this->track($user, 'daily_check_in', 1, $ref);
        return true;
    }

    public function hasCheckedInToday(User $user): bool
    {
        $row = DailyQuestProgress::where('user_id', $user->id)
            ->where('quest_type', 'daily_check_in')
            ->where('quest_date', $this->today()->toDateString())
            ->first();

        return $row && $row->progress >= $row->target;
    }

    // ─── Progress reading ─────────────────────────────────────────────────

    /**
     * Returns today's progress rows keyed by quest_type.
     * Rolling quests are fetched by sentinel date and merged in.
     */
    public function getTodayProgress(User $user): array
    {
        $today = $this->today()->toDateString();

        $daily = DailyQuestProgress::where('user_id', $user->id)
            ->where('quest_date', $today)
            ->get()
            ->keyBy('quest_type');

        $rolling = DailyQuestProgress::where('user_id', $user->id)
            ->where('quest_date', self::ROLLING_DATE)
            ->get()
            ->keyBy('quest_type');

        // EloquentCollection::merge() re-indexes by PK; use plain array_merge
        // so the quest_type string keys from keyBy() are preserved.
        // Rolling entries override daily entries on key collision.
        return array_merge($daily->all(), $rolling->all());
    }

    // ─── Message rendering ────────────────────────────────────────────────

    /**
     * Builds the quest list message. Text wording is unchanged; only
     * the ✅/❌ icons and (n/target) counters update dynamically.
     */
    public function buildQuestMessage(User $user): string
    {
        $progress = $this->getTodayProgress($user);
        $reward   = number_format($this->rewardPerQuest(), 2);

        $text  = "Daily quests are updated at 00:00 daily. Complete quests to earn rewards. ";
        $text .= "Once a quest is completed, click on 'Claim Rewards' to receive your rewards.\n\n";
        $text .= "<u><b>Individual Bot Tasks</b></u>\n";

        foreach (self::INDIVIDUAL_QUESTS as $key => $def) {
            $text .= $this->renderQuestLine($progress[$key] ?? null, $def['label'], $def['target']);
        }

        $text .= "\n<u><b>Global Tasks</b></u>\n";

        foreach (self::GLOBAL_QUESTS as $key => $def) {
            $text .= $this->renderQuestLine($progress[$key] ?? null, $def['label'], $def['target']);
        }

        $text .= "\n<b>Rewards per quest:</b> {$reward} TRX";

        return $text;
    }

    private function renderQuestLine(?DailyQuestProgress $row, string $label, int $target): string
    {
        if ($row && $row->isCompleted() && $row->claimed) {
            return "✅ {$label} (Claimed)\n";
        }

        $current = $row ? (int) $row->progress : 0;
        $done    = $current >= $target;
        $icon    = $done ? '✅' : '❌';

        return "{$icon} {$label} ({$current}/{$target})\n";
    }

    // ─── Claim rewards ────────────────────────────────────────────────────

    /**
     * Finds all completed-but-unclaimed quests for today (+ rolling), credits the
     * user, marks them claimed, and returns the count and total TRX awarded.
     *
     * Rolling quests (get_10_times_daily_bonus) have their progress reset to 0
     * after claiming so the user can accumulate toward the next milestone.
     */
    public function claimCompleted(User $user, TransactionService $transactionService): array
    {
        return DB::transaction(function () use ($user, $transactionService) {
            $today = $this->today()->toDateString();

            // Lock daily unclaimed completed rows
            $dailyRows = DailyQuestProgress::where('user_id', $user->id)
                ->where('quest_date', $today)
                ->where('claimed', false)
                ->whereColumn('progress', '>=', 'target')
                ->lockForUpdate()
                ->get();

            // Lock rolling unclaimed completed rows
            $rollingRows = DailyQuestProgress::where('user_id', $user->id)
                ->where('quest_date', self::ROLLING_DATE)
                ->where('claimed', false)
                ->whereColumn('progress', '>=', 'target')
                ->lockForUpdate()
                ->get();

            $allUnclaimed = $dailyRows->merge($rollingRows);

            if ($allUnclaimed->isEmpty()) {
                return ['count' => 0, 'total_trx' => 0.0];
            }

            $reward   = $this->rewardPerQuest();
            $count    = $allUnclaimed->count();
            $totalTrx = round($reward * $count, 8);
            $now      = now();

            // Mark daily quests as claimed
            $dailyIds = $dailyRows->pluck('id')->all();
            if (!empty($dailyIds)) {
                DailyQuestProgress::whereIn('id', $dailyIds)
                    ->update(['claimed' => true, 'claimed_at' => $now, 'reward_amount' => $reward]);
            }

            // For rolling quests: reset progress so the user can earn the next milestone
            foreach ($rollingRows as $row) {
                $row->update(['progress' => 0, 'claimed' => false, 'reward_amount' => $reward]);
            }

            // Credit balance
            $user->increment('balance', $totalTrx);

            $transactionService->createTransaction(
                $user,
                'daily_quest_reward',
                $totalTrx,
                "Daily quest rewards ({$count} quest(s) completed)",
                "dq_reward_{$user->id}_{$today}_" . time()
            );

            return ['count' => $count, 'total_trx' => $totalTrx];
        });
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    public function getUnclaimedCompletedCount(User $user): int
    {
        $today = $this->today()->toDateString();

        $daily = DailyQuestProgress::where('user_id', $user->id)
            ->where('quest_date', $today)
            ->where('claimed', false)
            ->whereColumn('progress', '>=', 'target')
            ->count();

        $rolling = DailyQuestProgress::where('user_id', $user->id)
            ->where('quest_date', self::ROLLING_DATE)
            ->where('claimed', false)
            ->whereColumn('progress', '>=', 'target')
            ->count();

        return $daily + $rolling;
    }

    public function totalQuestCount(): int
    {
        return count(self::INDIVIDUAL_QUESTS) + count(self::GLOBAL_QUESTS);
    }
}
