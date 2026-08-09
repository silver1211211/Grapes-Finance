<?php

namespace App\Services;

use App\Models\AdminRedPacketClaim;
use App\Models\AdminRedPacketTask;
use App\Models\RedPacket;
use App\Models\RedPacketActivityLog;
use App\Models\RedPacketBatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RedPacketService
{
    // ─── Admin Task ───────────────────────────────────────────────────────────

    public function getActiveAdminTask(): ?AdminRedPacketTask
    {
        return AdminRedPacketTask::where('status', 'active')
            ->whereColumn('claimed_count', '<', 'total_claims')
            ->latest()
            ->first();
    }

    /** Returns ALL active admin tasks (not just the newest one). */
    public function getActiveAdminTasks(): \Illuminate\Database\Eloquent\Collection
    {
        return AdminRedPacketTask::where('status', 'active')
            ->whereColumn('claimed_count', '<', 'total_claims')
            ->latest()
            ->get();
    }

    /** Return active admin tasks that the given user has not claimed. */
    public function getActiveAdminTasksForUser(User $user): \Illuminate\Database\Eloquent\Collection
    {
        return AdminRedPacketTask::where('status', 'active')
            ->whereColumn('claimed_count', '<', 'total_claims')
            ->whereDoesntHave('claimRecords', function ($query) use ($user): void {
                $query->where('user_id', $user->id);
            })
            ->latest()
            ->get();
    }

    public function createAdminTask(array $data): AdminRedPacketTask
    {
        return AdminRedPacketTask::create([
            'title'                 => $data['title'] ?? null,
            'total_claims'          => (int) $data['total_claims'],
            'total_trx_reward_pool' => (float) $data['total_trx_reward_pool'],
            'claimed_count'         => 0,
            'total_claimed_amount'  => 0,
            'status'                => $data['status'] ?? 'active',
            'claim_link_url'        => $data['claim_link_url'] ?? null,
        ]);
    }

    public function updateAdminTask(AdminRedPacketTask $task, array $data): AdminRedPacketTask
    {
        $newTotalClaims = (int) $data['total_claims'];
        $newPool        = (float) $data['total_trx_reward_pool'];

        // Force inactive if new limits are below what's already been distributed
        if ($newTotalClaims < $task->claimed_count || $newPool < (float) $task->total_claimed_amount) {
            $newStatus = 'inactive';
        } else {
            $newStatus = 'active';
        }

        $task->update([
            'title'                 => $data['title'] ?? null,
            'total_claims'          => $newTotalClaims,
            'total_trx_reward_pool' => $newPool,
            'claim_link_url'        => $data['claim_link_url'] ?? null,
            'status'                => $newStatus,
        ]);

        return $task->fresh();
    }

    public function calculateAdminTaskRemainingPool(AdminRedPacketTask $task): float
    {
        return max(0.0, (float) $task->total_trx_reward_pool - (float) $task->total_claimed_amount);
    }

    public function calculateAdminTaskRemainingClaims(AdminRedPacketTask $task): int
    {
        return max(0, $task->total_claims - $task->claimed_count);
    }

    public function hasUserClaimedAdminTask(User $user, AdminRedPacketTask $task): bool
    {
        return AdminRedPacketClaim::where('admin_red_packet_task_id', $task->id)
            ->where('user_id', $user->id)
            ->exists();
    }

    public function claimAdminTask(User $user, AdminRedPacketTask $task): array
    {
        // Quick pre-check outside the lock
        if ($this->hasUserClaimedAdminTask($user, $task)) {
            return ['success' => false, 'message' => 'already_claimed'];
        }

        if (!$task->isActive()) {
            return ['success' => false, 'message' => 'task_not_active'];
        }

        $claimRecord = null;
        $claimAmount = 0.0;
        $error       = null;

        DB::transaction(function () use ($user, $task, &$claimRecord, &$claimAmount, &$error) {
            $lockedTask = AdminRedPacketTask::lockForUpdate()->find($task->id);

            if (!$lockedTask || !$lockedTask->isActive()) {
                $error = 'task_not_active';
                return;
            }

            // Race-condition guard inside the lock
            if (AdminRedPacketClaim::where('admin_red_packet_task_id', $lockedTask->id)
                    ->where('user_id', $user->id)->exists()) {
                $error = 'already_claimed';
                return;
            }

            $remainingPool   = $this->calculateAdminTaskRemainingPool($lockedTask);
            $remainingClaims = $this->calculateAdminTaskRemainingClaims($lockedTask);

            if ($remainingClaims <= 0 || $remainingPool <= 0) {
                $error = 'task_not_active';
                return;
            }

            // Lucky-money style distribution
            $claimAmount = $this->calculateLuckyAmount($remainingPool, $remainingClaims);

            $balanceBefore = (float) $user->balance;
            $reference = 'admin_redpacket_claim_' . $lockedTask->id . '_' . $user->id . '_' . time();

            $claimRecord = AdminRedPacketClaim::create([
                'admin_red_packet_task_id' => $lockedTask->id,
                'user_id'                  => $user->id,
                'telegram_id'              => (string) $user->telegram_id,
                'amount'                   => $claimAmount,
                'balance_before'           => $balanceBefore,
                'balance_after'            => $balanceBefore + $claimAmount,
                'reference'                => $reference,
                'status'                   => 'claimed',
                'claimed_at'               => now(),
            ]);

            // Credit user
            $user->increment('balance', $claimAmount);

            // Update task counters atomically
            $lockedTask->increment('claimed_count');
            $lockedTask->increment('total_claimed_amount', $claimAmount);
            $lockedTask->refresh();
            $lockedTask->checkAndComplete();

            // Transaction record
            app(TransactionService::class)->createTransaction(
                $user,
                'admin_red_packet_claim',
                $claimAmount,
                'Admin Red Packet reward' . ($lockedTask->title ? ' — ' . $lockedTask->title : ''),
                $reference
            );

            // Activity log
            $this->logRedPacketActivity('admin_task_claim', [
                'user_id'     => $user->id,
                'telegram_id' => (string) $user->telegram_id,
                'related_id'  => $lockedTask->id,
                'amount'      => $claimAmount,
                'reference'   => $reference,
            ]);
        });

        if ($error) {
            return ['success' => false, 'message' => $error];
        }

        // Quest tracking outside the transaction to avoid nested locks
        try {
            app(DailyQuestService::class)->track(
                $user,
                'collect_5_red_packets',
                1,
                'admin_rp_claim_' . $claimRecord->id . '_' . $user->id
            );
        } catch (\Throwable $e) {
            Log::warning('RedPacketService: quest tracking failed — ' . $e->getMessage());
        }

        return ['success' => true, 'amount' => $claimAmount, 'record' => $claimRecord];
    }

    // ─── User Packet Batch ────────────────────────────────────────────────────

    public function createUserRedPacketBatch(User $user, float $amount, int $count): RedPacketBatch
    {
        $reference = 'redpacket_create_' . $user->id . '_' . time();

        return RedPacketBatch::create([
            'sender_user_id'     => $user->id,
            'sender_telegram_id' => (string) $user->telegram_id,
            'total_amount'       => $amount,
            'packet_count'       => $count,
            'claimed_count'      => 0,
            'status'             => 'active',
            'reference'          => $reference,
        ]);
    }

    public function trackRedPacketCreation(User $user, RedPacketBatch $batch): void
    {
        $this->logRedPacketActivity('user_packet_create', [
            'user_id'     => $user->id,
            'telegram_id' => (string) $user->telegram_id,
            'related_id'  => $batch->id,
            'amount'      => (float) $batch->total_amount,
            'reference'   => $batch->reference,
        ]);
    }

    public function trackRedPacketClaim(User $user, RedPacket $packet): void
    {
        $this->logRedPacketActivity('user_packet_claim', [
            'user_id'     => $user->id,
            'telegram_id' => (string) $user->telegram_id,
            'related_id'  => $packet->id,
            'amount'      => (float) $packet->reward_trx,
            'reference'   => 'redpacket_claim_' . $packet->id . '_' . $user->id,
        ]);
    }

    // ─── Shared ───────────────────────────────────────────────────────────────

    public function logRedPacketActivity(string $type, array $data): void
    {
        try {
            RedPacketActivityLog::create([
                'type'        => $type,
                'user_id'     => $data['user_id'] ?? null,
                'telegram_id' => $data['telegram_id'] ?? null,
                'related_id'  => $data['related_id'] ?? null,
                'amount'      => $data['amount'] ?? null,
                'reference'   => $data['reference'] ?? null,
                'metadata'    => $data['metadata'] ?? null,
            ]);
        } catch (\Throwable $e) {
            // Non-critical — never let logging break the main flow
            Log::warning('RedPacketService: activity log failed — ' . $e->getMessage());
        }
    }

    // ─── Private helpers ─────────────────────────────────────────────────────

    private function calculateLuckyAmount(float $remainingPool, int $remainingSlots): float
    {
        if ($remainingSlots <= 1 || $remainingPool <= 0) {
            return round(max($remainingPool, 0), 8);
        }

        $minPerSlot = 0.00000001;
        $maxAllowed = $remainingPool - ($minPerSlot * ($remainingSlots - 1));

        if ($maxAllowed <= $minPerSlot) {
            return round($minPerSlot, 8);
        }

        $avg       = $remainingPool / $remainingSlots;
        $maxAmount = min($avg * 2, $maxAllowed);
        $amount    = $minPerSlot + (($maxAmount - $minPerSlot) * mt_rand() / mt_getrandmax());

        return round(max($minPerSlot, min($amount, $maxAllowed)), 8);
    }
}
