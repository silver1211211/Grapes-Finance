<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;

class ReferralService
{
    public function __construct(
        private TransactionService $transactionService,
        private SettingsService $settings,
    ) {}

    public function generateReferralCode(User $user): string
    {
        if ($user->referral_code) {
            return $user->referral_code;
        }

        return 'GF' . $user->telegram_id;
    }

    /**
     * Phase 1 (on /start click): store the referral code as pending.
     * Does NOT set referral_parent_id or credit any bonus.
     * Returns the referrer so the caller can send the "not yet counted" notification.
     */
    public function storePendingReferral(User $user, string $referralCode): ?User
    {
        // Already finalized or already has a pending code stored
        if ($user->referral_parent_id || $user->referred_by) {
            return null;
        }

        $referrer = User::where('referral_code', $referralCode)->first();
        if (!$referrer) {
            return null;
        }

        // Prevent self-referral
        if ($referrer->telegram_id === $user->telegram_id) {
            return null;
        }

        $user->update(['referred_by' => $referralCode]);

        return $referrer;
    }

    /**
     * Phase 2 (on channel join confirmed): complete the referral.
     * Sets referral_parent_id, creates the Referral record, credits bonuses to all uplines.
     * Returns the direct referrer so the caller can send the "+X TRX" notification.
     */
    public function finalizeReferral(User $user): ?User
    {
        if ($user->referral_parent_id || !$user->referred_by) {
            return null;
        }

        $referrer = User::where('referral_code', $user->referred_by)->first();
        if (!$referrer) {
            return null;
        }

        DB::transaction(function () use ($user, $referrer) {
            $user->update(['referral_parent_id' => $referrer->id]);

            Referral::create([
                'referrer_id'        => $referrer->id,
                'referred_user_id'   => $user->id,
                'level'              => 1,
                'referral_code_used' => $user->referred_by,
            ]);
        });

        // Credit instant bonuses to all uplines after the transaction commits
        $this->creditInstantBonuses($user->fresh());
        app(LuckyDrawService::class)->creditReferral($referrer, $user->id);

        return $referrer->fresh();
    }

    public function getReferralLink(User $user): string
    {
        $botUsername = config('telegram.bot_username');
        return "https://t.me/{$botUsername}?start={$user->referral_code}";
    }

    public function getDirectReferrals(User $user): \Illuminate\Database\Eloquent\Collection
    {
        return User::where('referral_parent_id', $user->id)->get();
    }

    public function getUplines(User $user, int $maxLevels = 5): array
    {
        $uplines = [];
        $current = $user;

        for ($level = 1; $level <= $maxLevels; $level++) {
            if (!$current->referral_parent_id) {
                break;
            }

            $parent = User::find($current->referral_parent_id);
            if (!$parent) {
                break;
            }

            $uplines[] = ['level' => $level, 'user' => $parent];
            $current   = $parent;
        }

        return $uplines;
    }

    public function getReferralTree(User $user, int $maxLevel = 5): array
    {
        $tree  = [];
        $queue = [['user' => $user, 'level' => 0]];

        while (!empty($queue)) {
            $item    = array_shift($queue);
            $current = $item['user'];
            $level   = $item['level'];

            if ($level >= $maxLevel) {
                continue;
            }

            $children = User::where('referral_parent_id', $current->id)->get();

            foreach ($children as $child) {
                $nextLevel = $level + 1;
                $tree[]    = ['user' => $child, 'level' => $nextLevel];
                $queue[]   = ['user' => $child, 'level' => $nextLevel];
            }
        }

        return $tree;
    }

    public function getReferralStats(User $user): array
    {
        $l1Ids = User::where('referral_parent_id', $user->id)->pluck('id');
        $l1Count = $l1Ids->count();

        $l2Ids   = $l1Ids->isEmpty() ? collect() : User::whereIn('referral_parent_id', $l1Ids)->pluck('id');
        $l2Count = $l2Ids->count();

        $l3Ids   = $l2Ids->isEmpty() ? collect() : User::whereIn('referral_parent_id', $l2Ids)->pluck('id');
        $l3Count = $l3Ids->count();

        $l4Ids   = $l3Ids->isEmpty() ? collect() : User::whereIn('referral_parent_id', $l3Ids)->pluck('id');
        $l4Count = $l4Ids->count();

        $l5Ids   = $l4Ids->isEmpty() ? collect() : User::whereIn('referral_parent_id', $l4Ids)->pluck('id');
        $l5Count = $l5Ids->count();

        return [
            'referral_link'           => $this->getReferralLink($user),
            'referral_code'           => $user->referral_code,
            'direct_referrals'        => $l1Count,
            'level_1_count'           => $l1Count,
            'level_2_count'           => $l2Count,
            'level_3_count'           => $l3Count,
            'level_4_count'           => $l4Count,
            'level_5_count'           => $l5Count,
            'total_team_count'        => $l1Count + $l2Count + $l3Count + $l4Count + $l5Count,
            'total_referral_earnings' => 0,
        ];
    }

    public function creditDepositCommission(User $depositor, float $depositAmount, int $depositId): void
    {
        if ($this->settings->get('referral_commission_on_deposit', 'no') !== 'yes' || !$depositor->referral_parent_id) return;
        $referrer=User::lockForUpdate()->find($depositor->referral_parent_id);if(!$referrer)return;
        $percent=(float)$this->settings->get('referral_level_1_percent','20');
        $base=$depositAmount*($percent/100);$bonus=$referrer->isPremium()?$base*(float)config('premium.referral_bonus_multiplier'):$base;
        $reference="referral_deposit_{$depositId}_{$referrer->id}";if($bonus<=0||Transaction::where('reference',$reference)->exists())return;
        Transaction::create([
            'user_id'=>$referrer->id,'telegram_id'=>$referrer->telegram_id,'type'=>'referral_commission','amount'=>$bonus,
            'balance_before'=>(float)$referrer->balance,'balance_after'=>(float)$referrer->balance,
            'description'=>"Referral deposit bonus from {$depositor->telegram_id}",'reference'=>$reference,
            'metadata'=>['ledger'=>'promotional_points'],
        ]);
        $referrer->increment('promotional_points',$bonus);
    }

    /**
     * Return today's top referral earners and contest timing information.
     * All positive referral transaction types count toward the daily score.
     */
    public function getDailyRanking(?Carbon $at = null): array
    {
        $timezone = (string) $this->settings->get('admin_timezone', 'UTC');
        $localNow = ($at ?? now())->copy()->setTimezone($timezone);
        $startUtc = $localNow->copy()->startOfDay()->utc();
        $endUtc   = $localNow->copy()->endOfDay()->utc();

        $leaders = Transaction::query()
            ->join('users', 'users.id', '=', 'transactions.user_id')
            ->where('transactions.type', 'like', 'referral%')
            ->where('transactions.amount', '>', 0)
            ->whereBetween('transactions.created_at', [$startUtc, $endUtc])
            ->selectRaw(
                'transactions.user_id, users.telegram_id, users.username, users.first_name, users.last_name, SUM(transactions.amount) as referral_earnings'
            )
            ->groupBy(
                'transactions.user_id',
                'users.telegram_id',
                'users.username',
                'users.first_name',
                'users.last_name'
            )
            ->orderByDesc('referral_earnings')
            ->orderBy('transactions.user_id')
            ->limit(10)
            ->get();

        return [
            'leaders'           => $leaders,
            'timezone'          => $timezone,
            'seconds_remaining' => max(0, $localNow->diffInSeconds($localNow->copy()->endOfDay(), false)),
        ];
    }

    // ─── Internal bonus crediting ─────────────────────────────────────────

    private function creditInstantBonuses(User $newUser): void
    {
        $bonuses = [];
        for ($i = 1; $i <= 5; $i++) {
            $bonuses[$i] = (float) $this->settings->get("referral_instant_bonus_level_{$i}", '0');
        }

        $current = $newUser;

        for ($level = 1; $level <= 5; $level++) {
            if (!$current->referral_parent_id) {
                break;
            }

            $upline = User::find($current->referral_parent_id);
            if (!$upline) {
                break;
            }

            $bonus = $bonuses[$level] ?? 0;

            if ($bonus > 0) {
                $this->creditSingleBonus($upline, $newUser, $level, $bonus);
            }

            $current = $upline;
        }
    }

    private function creditSingleBonus(User $upline, User $newUser, int $level, float $bonus): void
    {
        $reference = "ref_instant_l{$level}_{$newUser->id}";

        try {
            DB::transaction(function () use ($upline, $newUser, $level, $bonus, $reference) {
                if (Transaction::where('reference', $reference)->exists()) {
                    return;
                }

                $locked = User::lockForUpdate()->find($upline->id);

                Transaction::create([
                    'user_id' => $locked->id,
                    'telegram_id' => $locked->telegram_id,
                    'type' => 'referral_bonus',
                    'amount' => $bonus,
                    'balance_before' => (float) $locked->balance,
                    'balance_after' => (float) $locked->balance,
                    'description' => "Level {$level} referral bonus from " . trim("{$newUser->first_name} {$newUser->last_name}"),
                    'reference' => $reference,
                    'metadata' => ['ledger' => 'promotional_points', 'referral_level' => $level],
                ]);

                $locked->increment('promotional_points', $bonus);
            });
        } catch (\Throwable $e) {
            Log::error("ReferralService: L{$level} instant bonus failed", [
                'upline_id'   => $upline->id,
                'new_user_id' => $newUser->id,
                'error'       => $e->getMessage(),
            ]);
        }
    }
}
