<?php

namespace App\Services;

use App\Jobs\ConfirmTronWithdrawalJob;
use App\Models\Withdrawal;
use App\Models\WithdrawalPayoutAudit;
use App\Support\TronAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WithdrawalPayoutService
{
    public function __construct(
        private TronSignerClient $signer,
        private WithdrawalService $withdrawals,
        private NotificationService $notifications,
    ) {}

    public function process(int $id, string $source, string $admin, ?string $chatId = null): void
    {
        $candidate = Withdrawal::findOrFail($id);
        if (hash_equals((string) config('treasury.address'), trim((string) $candidate->wallet_address))) {
            $this->failSafely($candidate, 'TREASURY_SELF_TRANSFER', 'TRON does not allow the treasury wallet to send TRX to itself. Set a different destination wallet before creating another withdrawal.', $source, $admin, 'payout_blocked_self_transfer');
            return;
        }

        $withdrawal = DB::transaction(function () use ($id, $source, $admin, $chatId) {
            $locked = Withdrawal::lockForUpdate()->findOrFail($id);
            if ($locked->txid || $locked->status === 'broadcasted') return $locked;
            if (!in_array($locked->status, ['pending', 'failed'], true)) throw new RuntimeException('Withdrawal is not safely processable.');
            if (!TronAddress::isValid($locked->wallet_address)) throw new RuntimeException('Destination is not a valid TRON Base58Check address.');
            if ((int) $locked->payout_sun <= 0) throw new RuntimeException('Withdrawal payout amount is invalid.');

            $locked->update([
                'status' => 'processing', 'processing_at' => now(), 'processing_source' => $source,
                'processing_admin_id' => $admin, 'admin_chat_id' => $chatId,
                'failure_code' => null, 'failure_description' => null,
            ]);
            $this->audit($locked, 'processing_started', $source, $admin);
            return $locked;
        });

        if ($withdrawal->txid) {
            ConfirmTronWithdrawalJob::dispatch($withdrawal->id);
            return;
        }

        try {
            $balance = $this->signer->balance();
            $balanceSun = (int) ($balance['balanceSun'] ?? -1);
            $requiredSun = (int) $withdrawal->payout_sun + (int) config('treasury.safety_reserve_sun');
            if ($balanceSun < 0) throw new RuntimeException('Treasury signer returned an invalid balance.');
            if ($balanceSun < $requiredSun) {
                $this->failSafely($withdrawal, 'INSUFFICIENT_TREASURY_BALANCE', 'Treasury balance is insufficient for this payout after the safety reserve.', $source, $admin, 'payout_blocked_insufficient_treasury');
                return;
            }

            $result = $this->signer->payout($withdrawal->idempotency_key, $withdrawal->wallet_address, (int) $withdrawal->payout_sun);
            $txid = $result['txid'] ?? null;
            if (!$txid) throw new RuntimeException('Signer did not return a transaction identifier.');

            DB::transaction(function () use ($withdrawal, $txid, $result) {
                $locked = Withdrawal::lockForUpdate()->findOrFail($withdrawal->id);
                if ($locked->txid && $locked->txid !== $txid) throw new RuntimeException('Conflicting transaction identifier; manual review required.');
                $locked->update([
                    'txid' => $txid, 'status' => 'broadcasted',
                    'broadcast_at' => $locked->broadcast_at ?? now(),
                    'retry_count' => $locked->retry_count + 1,
                ]);
                $this->audit($locked, 'broadcasted', 'system', null, ['txid' => $txid, 'replayed' => (bool) ($result['replayed'] ?? false)]);
            });

            $withdrawal->refresh();
            $this->withdrawals->editAdminWithdrawalMessage($withdrawal);
            ConfirmTronWithdrawalJob::dispatch($withdrawal->id)->delay(now()->addSeconds(15));
        } catch (\Throwable $error) {
            $query = null;
            try {
                $query = $this->signer->query(null, $withdrawal->idempotency_key);
            } catch (\Throwable $queryError) {
                Log::warning('Withdrawal signer recovery query failed', ['withdrawal_id' => $withdrawal->id, 'reference' => $withdrawal->reference, 'error' => $queryError->getMessage()]);
            }

            if (!empty($query['txid']) && ($query['status'] ?? null) !== 'signed') {
                Withdrawal::whereKey($withdrawal->id)->update(['txid' => $query['txid'], 'status' => 'broadcasted', 'broadcast_at' => now(), 'failure_code' => null, 'failure_description' => null]);
                ConfirmTronWithdrawalJob::dispatch($withdrawal->id);
                return;
            }

            [$code, $description] = $this->classifyFailure($error);
            Withdrawal::whereKey($withdrawal->id)->update(['status' => 'failed', 'failure_code' => $code, 'failure_description' => $description, 'retry_count' => DB::raw('retry_count + 1')]);
            $withdrawal->refresh();
            $this->audit($withdrawal, 'payout_failed_safely', $source, $admin, ['failure_code' => $code, 'exception' => $error->getMessage()]);
            Log::error('Withdrawal payout failed safely', ['withdrawal_id' => $withdrawal->id, 'reference' => $withdrawal->reference, 'failure_code' => $code, 'error' => $error->getMessage(), 'broadcast_verified' => false]);
            $this->withdrawals->editAdminWithdrawalMessage($withdrawal);
            $this->withdrawals->notifyTelegramAdminOutcome($withdrawal);
            throw $error;
        }
    }

    public function confirm(int $id): bool
    {
        $withdrawal = Withdrawal::findOrFail($id);
        if ($withdrawal->status === 'approved' && $withdrawal->confirmed_at && $withdrawal->txid) {
            $this->withdrawals->editAdminWithdrawalMessage($withdrawal);
            $this->withdrawals->notifyUserWithdrawalApproved($withdrawal);
            if ($withdrawal->user) {
                $this->notifications->sendWithdrawalNotification($withdrawal, $withdrawal->user);
            }
            $this->withdrawals->notifyTelegramAdminOutcome($withdrawal);
            return true;
        }
        if (!$withdrawal->txid || !in_array($withdrawal->status, ['broadcasted', 'review_required'], true)) return true;

        try {
            $result = $this->signer->query($withdrawal->txid, $withdrawal->idempotency_key);
            $status = $result['status'] ?? 'pending';
            $confirmations = (int) ($result['confirmations'] ?? 0);
            $withdrawal->update(['last_blockchain_check_at' => now(), 'confirmations' => $confirmations]);
            if ($status === 'confirmed' && $confirmations >= (int) config('treasury.required_confirmations')) {
                $withdrawal->update(['status' => 'approved', 'approved_at' => now(), 'confirmed_at' => now(), 'failure_code' => null, 'failure_description' => null]);
                $this->audit($withdrawal, 'confirmed', 'system', null, ['txid' => $withdrawal->txid, 'confirmations' => $confirmations]);
                $this->withdrawals->editAdminWithdrawalMessage($withdrawal);
                $this->withdrawals->notifyUserWithdrawalApproved($withdrawal);
                if ($withdrawal->user) {
                    $this->notifications->sendWithdrawalNotification($withdrawal, $withdrawal->user);
                }
                $this->withdrawals->notifyTelegramAdminOutcome($withdrawal);
                return true;
            }
            if ($status === 'failed') {
                $withdrawal->update(['status' => 'review_required', 'failure_code' => 'CHAIN_FAILED', 'failure_description' => 'The broadcast transaction requires manual review.']);
                $this->withdrawals->editAdminWithdrawalMessage($withdrawal);
                $this->withdrawals->notifyTelegramAdminOutcome($withdrawal);
                return true;
            }
            return false;
        } catch (\Throwable $error) {
            $withdrawal->update(['last_blockchain_check_at' => now()]);
            Log::warning('Withdrawal confirmation check failed', ['withdrawal_id' => $withdrawal->id, 'reference' => $withdrawal->reference, 'error' => $error->getMessage()]);
            return false;
        }
    }

    private function failSafely(Withdrawal $withdrawal, string $code, string $description, string $source, string $admin, string $event): void
    {
        $withdrawal->update(['status' => 'failed', 'processing_source' => $source, 'processing_admin_id' => $admin, 'failure_code' => $code, 'failure_description' => $description]);
        $this->audit($withdrawal, $event, $source, $admin, ['failure_code' => $code]);
        Log::warning('Withdrawal payout blocked safely', ['withdrawal_id' => $withdrawal->id, 'reference' => $withdrawal->reference, 'failure_code' => $code]);
        $this->withdrawals->editAdminWithdrawalMessage($withdrawal);
        $this->withdrawals->notifyTelegramAdminOutcome($withdrawal);
    }

    private function classifyFailure(\Throwable $error): array
    {
        $message = strtolower($error->getMessage());
        return match (true) {
            str_contains($message, 'unauthorized') => ['SIGNER_AUTHENTICATION_FAILED', 'Treasury signer authentication failed.'],
            str_contains($message, 'invalid_request') => ['SIGNER_INVALID_REQUEST', 'Treasury signer rejected invalid payout data.'],
            str_contains($message, 'idempotency_conflict') => ['IDEMPOTENCY_CONFLICT', 'The payout reference conflicts with an earlier request and requires review.'],
            str_contains($message, 'broadcast_rejected') => ['BROADCAST_REJECTED', 'The TRON network rejected the transaction before a broadcast could be verified.'],
            str_contains($message, 'connection') || str_contains($message, 'timed out') => ['SIGNER_UNAVAILABLE', 'The treasury signer or TRON network was temporarily unavailable. Safe retry is available.'],
            default => ['SIGNER_REQUEST_FAILED', 'Payout could not be verified as broadcast. Safe retry is available.'],
        };
    }

    private function audit(Withdrawal $withdrawal, string $event, string $actorType, ?string $actor, array $context = []): void
    {
        WithdrawalPayoutAudit::create(['withdrawal_id' => $withdrawal->id, 'withdrawal_batch_id' => $withdrawal->withdrawal_batch_id, 'event' => $event, 'actor_type' => $actorType, 'actor_identifier' => $actor, 'context' => $context ?: null]);
    }
}
