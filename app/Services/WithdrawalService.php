<?php

namespace App\Services;

use App\Models\Deposit;
use App\Models\Referral;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Withdrawal;
use App\Models\BotVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Support\TronAddress;
use App\Support\TrxAmount;

class WithdrawalService
{
    public function __construct(
        private TelegramService $telegram,
        private TransactionService $transactionService,
        private SettingsService $settings,
        private NotificationService $notificationService,
    ) {}

    // ── Settings helpers ─────────────────────────────────────────────────

    public function getSettings(): array
    {
        return [
            'enabled'                      => $this->settings->get('withdrawals_enabled', 'active'),
            'min_withdrawal'               => (float) $this->settings->get('minimum_withdrawal_amount', 10),
            'fee'                          => (float) $this->settings->get('withdrawal_fee', 2),
            'limit_percent'                => (float) $this->settings->get('withdrawal_limit_percent', 30),
            'required_affiliate_count'     => (int)   $this->settings->get('required_affiliate_count', 10),
            'affiliate_boost_required'     => (float) $this->settings->get('affiliate_boost_required_earnings', 100),
            'affiliate_boost_amount'       => (float) $this->settings->get('affiliate_boost_amount', 20),
            'admin_telegram_id'            => (string) $this->settings->get('withdrawal_admin_telegram_id', '5951238801'),
        ];
    }

    // ── Eligibility check ────────────────────────────────────────────────

    /**
     * Returns eligibility data. Errors array contains named error keys.
     * Always returns 'limit_data' when basic checks pass.
     */
    public function checkWithdrawalEligibility(User $user): array
    {
        $cfg = $this->getSettings();

        if ($cfg['enabled'] !== 'active') {
            return ['eligible' => false, 'errors' => ['withdrawals_disabled'], 'data' => [], 'cfg' => $cfg];
        }

        if ($user->isPremium()) {
            return ['eligible'=>true,'errors'=>[],'data'=>$this->calculateWithdrawalLimit($user),'cfg'=>$cfg];
        }

        $balance        = (float) $user->balance;
        $currentVersion = BotVersion::current();
        $versionStartedAt = ($currentVersion?->version_number ?? 1) > 1 ? $currentVersion->activated_at : null;
        $affiliateCount = Referral::where('referrer_id', $user->id)->where('level', 1)
            ->when($versionStartedAt, fn ($query) => $query->where('created_at', '>=', $versionStartedAt))->count();
        $errors         = [];

        if ($balance < $cfg['min_withdrawal']) {
            $errors[] = 'insufficient_funds';
        }

        if ($affiliateCount < $cfg['required_affiliate_count']) {
            $errors[] = 'low_affiliate_count';
        }

        if (!empty($errors)) {
            return [
                'eligible' => false,
                'errors'   => $errors,
                'data'     => [
                    'balance'                  => $balance,
                    'affiliate_count'          => $affiliateCount,
                    'required_affiliate_count' => $cfg['required_affiliate_count'],
                    'min_withdrawal'           => $cfg['min_withdrawal'],
                ],
                'cfg' => $cfg,
            ];
        }

        $limitData       = $this->calculateWithdrawalLimit($user);
        $requiredDeposit = (float) $this->settings->get('withdrawal_required_deposit', 20);

        // Activation gate: all-time deposits must reach the required minimum.
        // Skipped when affiliate boost is active — the user has already earned access via referrals.
        if (!$limitData['affiliate_boost_active'] && $limitData['total_deposits'] < $requiredDeposit) {
            return [
                'eligible' => false,
                'errors'   => ['insufficient_deposits'],
                'data'     => array_merge($limitData, ['required_deposit' => $requiredDeposit]),
                'cfg'      => $cfg,
            ];
        }

        if ($limitData['remaining_withdrawal_limit'] <= 0) {
            return [
                'eligible' => false,
                'errors'   => ['limit_exhausted'],
                'data'     => $limitData,
                'cfg'      => $cfg,
            ];
        }

        if ($limitData['remaining_withdrawal_limit'] < $cfg['min_withdrawal']) {
            return [
                'eligible' => false,
                'errors'   => ['low_withdrawal_limit'],
                'data'     => $limitData,
                'cfg'      => $cfg,
            ];
        }

        return ['eligible' => true, 'errors' => [], 'data' => $limitData, 'cfg' => $cfg];
    }

    // ── Limit calculation ────────────────────────────────────────────────

    public function calculateWithdrawalLimit(User $user): array
    {
        $cfg = $this->getSettings();
        $currentVersion = BotVersion::current();
        $versionStartedAt = ($currentVersion?->version_number ?? 1) > 1 ? $currentVersion->activated_at : null;

        $totalDeposits = (float) Deposit::where('user_id', $user->id)
            ->where('status', 'success')
            ->where('credited', true)
            ->when($versionStartedAt, fn ($query) => $query->where('created_at', '>=', $versionStartedAt))
            ->sum('amount');

        $depositLimit = $totalDeposits * (1 + $cfg['limit_percent'] / 100);

        $affiliateEarnings = (float) Transaction::where('user_id', $user->id)
            ->where('type', 'like', 'referral%')
            ->where('amount', '>', 0)
            ->when($versionStartedAt, fn ($query) => $query->where('created_at', '>=', $versionStartedAt))
            ->sum('amount');

        $boostActive  = $affiliateEarnings >= $cfg['affiliate_boost_required'];
        $boost        = $boostActive ? $cfg['affiliate_boost_amount'] : 0;
        $adminBonus   = (float) $user->withdrawal_limit_bonus;
        $totalLimit   = $depositLimit + $boost + $adminBonus;

        $totalWithdrawn = (float) Withdrawal::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'processing', 'broadcasted', 'approved', 'paid', 'rejected', 'failed', 'review_required'])
            ->when($versionStartedAt, fn ($query) => $query->where('created_at', '>=', $versionStartedAt))
            ->sum('amount');

        if ($user->isPremium()) {
            return ['balance'=>(float)$user->balance,'total_deposits'=>$totalDeposits,'deposit_limit'=>$depositLimit,'affiliate_earnings'=>$affiliateEarnings,'affiliate_boost_active'=>true,'affiliate_boost'=>0,'affiliate_boost_required'=>$cfg['affiliate_boost_required'],'total_withdrawal_limit'=>$totalWithdrawn+(float)$user->balance,'total_withdrawn'=>$totalWithdrawn,'remaining_withdrawal_limit'=>(float)$user->balance,'fee'=>$cfg['fee'],'min_withdrawal'=>0,'premium_unlimited'=>true];
        }

        $remainingLimit = max(0, $totalLimit - $totalWithdrawn);

        return [
            'balance'                    => (float) $user->balance,
            'total_deposits'             => $totalDeposits,
            'deposit_limit'              => $depositLimit,
            'affiliate_earnings'         => $affiliateEarnings,
            'affiliate_boost_active'     => $boostActive,
            'affiliate_boost'            => $boost,
            'affiliate_boost_required'   => $cfg['affiliate_boost_required'],
            'total_withdrawal_limit'     => $totalLimit,
            'total_withdrawn'            => $totalWithdrawn,
            'remaining_withdrawal_limit' => $remainingLimit,
            'fee'                        => $cfg['fee'],
            'min_withdrawal'             => $cfg['min_withdrawal'],
        ];
    }

    // ── Create withdrawal request ─────────────────────────────────────────

    public function createWithdrawalRequest(User $user, float $amount, string $wallet): Withdrawal
    {
        if (!TronAddress::isValid($wallet)) throw new \RuntimeException('Invalid TRON wallet address.');
        if (hash_equals((string) config('treasury.address'), trim($wallet))) {
            throw new \RuntimeException('Your withdrawal wallet cannot be the Grapes Finance treasury address. Please set a different TRX wallet.');
        }
        $amountSun = TrxAmount::toSun((string) $amount);
        $fee           = (float) $this->settings->get('withdrawal_fee', 2);
        $feeSun        = TrxAmount::toSun((string) $fee);
        if ($amountSun <= $feeSun) throw new \RuntimeException('Withdrawal must be greater than the configured fee.');
        $totalDeducted = $amount; // fee is deducted from the amount, not added on top
        $reference     = 'wdl_' . Str::random(12) . '_' . time();

        return DB::transaction(function () use ($user, $amount, $amountSun, $fee, $feeSun, $totalDeducted, $reference, $wallet) {
            $lockedUser = User::lockForUpdate()->findOrFail($user->id);
            $eligibility = $this->checkWithdrawalEligibility($lockedUser->fresh());
            if (!$eligibility['eligible']) throw new \RuntimeException('Withdrawal eligibility changed. Please try again.');
            // Internal ledgers retain 8-decimal accounting precision. Compare
            // only their spendable 6-decimal SUN portion without mutating or
            // rounding up the stored balance/withdrawal limit.
            $balanceSun = TrxAmount::toSunFloor((string) $lockedUser->balance);
            $limitSun = TrxAmount::toSunFloor((string) $eligibility['data']['remaining_withdrawal_limit']);
            $minSun = TrxAmount::toSun((string) $eligibility['data']['min_withdrawal']);
            if ($amountSun < $minSun || $amountSun > $balanceSun || $amountSun > $limitSun) throw new \RuntimeException('Amount exceeds the current locked balance or withdrawal limit.');

            $withdrawal = Withdrawal::create([
                'user_id'        => $lockedUser->id,
                'telegram_id'    => (string) $lockedUser->telegram_id,
                'amount'         => $amount,
                'fee'            => $fee,
                'total_deducted' => $totalDeducted,
                'net_amount'     => TrxAmount::fromSun($amountSun - $feeSun),
                'payout_sun'     => $amountSun - $feeSun,
                'blockchain_network' => config('treasury.network'),
                'idempotency_key' => (string) Str::uuid(),
                'currency'       => 'TRX',
                'wallet_address' => $wallet,
                'status'         => 'pending',
                'reference'      => $reference,
            ]);

            // Deduct balance immediately on request
            Transaction::create([
                'user_id'        => $lockedUser->id,
                'telegram_id'    => $lockedUser->telegram_id,
                'type'           => 'withdrawal',
                'amount'         => -$totalDeducted,
                'balance_before' => (float) $lockedUser->balance,
                'balance_after'  => (float) $lockedUser->balance - $totalDeducted,
                'description'    => 'Withdrawal request submitted',
                'reference'      => "withdrawal_submitted_{$withdrawal->id}",
                'metadata'       => [
                    'withdrawal_id'  => $withdrawal->id,
                    'wallet_address' => $wallet,
                    'fee'            => $fee,
                ],
            ]);

            $lockedUser->decrement('balance', $totalDeducted);

            return $withdrawal;
        });
    }

    // ── Notify admin ──────────────────────────────────────────────────────

    public function sendWithdrawalRequestToAdmin(Withdrawal $withdrawal): void
    {
        $cfg        = $this->getSettings();
        $adminId    = config('treasury.telegram_admin_id');
        $user       = $withdrawal->user;
        $limitData  = $this->calculateWithdrawalLimit($user);
        $completedCount = Withdrawal::where('user_id', $withdrawal->user_id)->where('status', 'approved')->count();
        $completedTotal = Withdrawal::where('user_id', $withdrawal->user_id)->where('status', 'approved')->sum('net_amount');

        $netAmount = number_format((float) $withdrawal->amount - (float) $withdrawal->fee, 8);

        $text =
            "🥤 <b>New Withdrawal Request</b>\n\n" .
            "👤 <b>User ID:</b> {$withdrawal->telegram_id}\n" .
            "📤 <b>Amount to Send:</b> {$netAmount} TRX\n" .
            "💸 <b>Fee:</b> {$withdrawal->fee} TRX\n" .
            "💳 <b>Deducted from Balance:</b> {$withdrawal->amount} TRX\n" .
            "🏦 <b>Wallet:</b> <code>{$withdrawal->wallet_address}</code>\n\n" .
            "📊 <b>User Balance:</b> " . number_format((float) $user->balance, 8) . " TRX\n" .
            "📈 <b>Withdrawal Limit:</b> " . number_format($limitData['total_withdrawal_limit'], 8) . " TRX\n" .
            "✅ <b>Remaining Limit:</b> " . number_format($limitData['remaining_withdrawal_limit'], 8) . " TRX\n" .
            "📚 <b>Completed withdrawals:</b> {$completedCount} • " . number_format((float) $completedTotal, 6) . " TRX\n\n" .
            "🧾 <b>Reference:</b> {$withdrawal->reference}\n" .
            "⏳ <b>Status:</b> Pending";

        $keyboard = [
            'inline_keyboard' => [[
                ['text' => '✅ Process', 'callback_data' => "admin_process_withdrawal:{$withdrawal->id}"],
                ['text' => '❌ Reject Withdrawal',  'callback_data' => "admin_reject_withdrawal:{$withdrawal->id}"],
            ]],
        ];

        $response    = $this->telegram->sendMessage($adminId, $text, ['reply_markup' => $keyboard]);
        $adminMsgId  = $response['result']['message_id'] ?? null;

        if ($adminMsgId) {
            $withdrawal->update(['admin_message_id' => (string) $adminMsgId]);
        }
    }

    // ── Approve withdrawal ────────────────────────────────────────────────

    public function approveWithdrawal(Withdrawal $withdrawal, ?string $approvedByTelegramId = null, ?string $txid = null): void
    {
        throw new \RuntimeException('Direct approval is disabled. Use the treasury payout processor and wait for on-chain confirmation.');
        /* Legacy implementation retained below for source compatibility; intentionally unreachable. */
        // Balance was already deducted when the request was submitted — just update status
        DB::transaction(function () use ($withdrawal, $approvedByTelegramId, $txid) {
            $locked = Withdrawal::lockForUpdate()->findOrFail($withdrawal->id);

            if ($locked->status !== 'pending') {
                throw new \RuntimeException('This withdrawal has already been processed.');
            }

            $locked->update([
                'status'                  => 'approved',
                'approved_by_telegram_id' => $approvedByTelegramId,
                'approved_at'             => now(),
                'txid'                    => $txid ? trim($txid) : null,
            ]);
        });

        $withdrawal->refresh();
        $this->editAdminWithdrawalMessage($withdrawal);
        $this->notifyUserWithdrawalApproved($withdrawal);

        $user = $withdrawal->user;
        if ($user) {
            $this->notificationService->sendWithdrawalNotification($withdrawal, $user);
        }
    }

    // ── Reject withdrawal ─────────────────────────────────────────────────

    public function rejectWithdrawal(Withdrawal $withdrawal, ?string $rejectedByTelegramId = null, ?string $source = null): void
    {
        $source ??= $rejectedByTelegramId ? 'telegram_admin' : 'web_admin';
        // Re-credit balance only — withdrawal limit stays consumed permanently
        DB::transaction(function () use ($withdrawal, $rejectedByTelegramId, $source) {
            $locked = Withdrawal::lockForUpdate()->findOrFail($withdrawal->id);

            if ($locked->status !== 'pending') {
                throw new \RuntimeException('This withdrawal has already been processed.');
            }

            $user          = User::lockForUpdate()->findOrFail($locked->user_id);
            $totalDeducted = (float) $locked->total_deducted;
            $refundRef     = "withdrawal_refunded_{$locked->id}";

            if (!Transaction::where('reference', $refundRef)->exists()) {
                Transaction::create([
                    'user_id'        => $user->id,
                    'telegram_id'    => $user->telegram_id,
                    'type'           => 'withdrawal_refund',
                    'amount'         => $totalDeducted,
                    'balance_before' => (float) $user->balance,
                    'balance_after'  => (float) $user->balance + $totalDeducted,
                    'description'    => 'Withdrawal rejected — balance refunded',
                    'reference'      => $refundRef,
                    'metadata'       => ['withdrawal_id' => $locked->id],
                ]);
            }

            $user->increment('balance', $totalDeducted);

            $locked->update([
                'status'                  => 'rejected',
                'rejected_by_telegram_id' => $rejectedByTelegramId,
                'rejected_at'             => now(),
                'processing_source'       => $source,
                'processing_admin_id'     => $rejectedByTelegramId,
            ]);
        });

        $withdrawal->refresh();
        $this->editAdminWithdrawalMessage($withdrawal);
        $this->notifyUserWithdrawalRejected($withdrawal);
        $this->notifyTelegramAdminOutcome($withdrawal);
    }

    // ── User notifications ────────────────────────────────────────────────

    public function notifyUserWithdrawalApproved(Withdrawal $withdrawal): void
    {
        $claimed = DB::transaction(function () use ($withdrawal): ?Withdrawal {
            $locked = Withdrawal::with('user')->lockForUpdate()->find($withdrawal->id);

            if (!$locked
                || $locked->status !== 'approved'
                || !$locked->confirmed_at
                || !$locked->txid
                || $locked->notification_sent
                || !$locked->user) {
                return null;
            }

            // Claim delivery before contacting Telegram. A concurrent queue retry
            // will see this flag and cannot send the same success message again.
            $locked->update(['notification_sent' => true]);

            return $locked;
        });

        if (!$claimed) return;

        $escape = static fn ($value): string => htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $netAmount = $this->formatTrxAmount($claimed->net_amount);
        $feeAmount = $this->formatTrxAmount($claimed->fee);
        $grossAmount = $this->formatTrxAmount($claimed->total_deducted);
        $wallet = $escape($claimed->wallet_address);
        $reference = $escape($claimed->reference);
        $txid = $escape($claimed->txid);

        $msg =
            "✅ <b><u>Withdrawal Successful</u></b>\n\n" .
            "<b>Received:</b> {$netAmount} TRX  |  <b>Fee:</b> {$feeAmount} TRX\n" .
            "<b>Deducted:</b> {$grossAmount} TRX  |  <b>Status:</b> Confirmed\n\n" .
            "<b>Wallet:</b> <u><code>{$wallet}</code></u>\n" .
            "<b>Reference:</b> <code>{$reference}</code>\n" .
            "<b>TXID:</b> <code>{$txid}</code>";

        $response = $this->telegram->sendMessage($claimed->user->telegram_id, $msg);

        if (is_array($response) && !($response['ok'] ?? false)) {
            // Telegram definitively rejected the request, so it is safe for a
            // later queue attempt to claim and retry it.
            Withdrawal::whereKey($claimed->id)->update(['notification_sent' => false]);
            throw new \RuntimeException('Telegram did not accept the withdrawal success notification.');
        }

        if ($response === null) {
            // A timeout has an ambiguous outcome: Telegram may have accepted
            // the message. Keep the claim so a retry cannot create a duplicate.
            throw new \RuntimeException('Telegram withdrawal notification delivery could not be verified.');
        }
    }

    private function formatTrxAmount(string|int|float|null $amount): string
    {
        $formatted = (string) $amount;

        if (str_contains($formatted, '.')) {
            $formatted = rtrim(rtrim($formatted, '0'), '.');
        }

        return $formatted === '' ? '0' : $formatted;
    }

    public function notifyUserWithdrawalRejected(Withdrawal $withdrawal): void
    {
        $user = $withdrawal->user;
        if (!$user) return;

        $msg =
            "❌ <b>Withdrawal Rejected</b>\n\n" .
            "Your withdrawal request has been rejected.\n\n" .
            "💰 <b>Amount:</b> {$withdrawal->amount} TRX\n" .
            "🧾 <b>Reference:</b> {$withdrawal->reference}\n\n" .
            "Your deducted amount has been refunded to your balance. Please contact support if you have questions.";

        $this->telegram->sendMessage($user->telegram_id, $msg);
        $withdrawal->update(['notification_sent' => true]);
    }

    // ── Edit admin message ────────────────────────────────────────────────

    public function editAdminWithdrawalMessage(Withdrawal $withdrawal): void
    {
        $adminMsgId = $withdrawal->admin_message_id;
        if (!$adminMsgId) return;

        $cfg    = $this->getSettings();
        $adminId = config('treasury.telegram_admin_id');

        $statusIcon = match ($withdrawal->status) {
            'approved' => '✅',
            'rejected' => '❌',
            'paid'     => '💰',
            default    => '⏳',
        };
        $statusText = ucfirst($withdrawal->status);
        $processedAt = ($withdrawal->approved_at ?? $withdrawal->rejected_at)?->format('Y-m-d H:i') . ' UTC';
        $netAmount = $this->formatTrxAmount($withdrawal->net_amount ?? max(0, (float) $withdrawal->amount - (float) $withdrawal->fee));

        $text =
            "🥤 <b>Withdrawal — {$statusIcon} {$statusText}</b>\n\n" .
            "👤 <b>User ID:</b> {$withdrawal->telegram_id}\n" .
            "💰 <b>Amount:</b> {$netAmount} TRX\n" .
            "💸 <b>Fee:</b> {$withdrawal->fee} TRX\n" .
            "📤 <b>Total Deducted:</b> {$withdrawal->total_deducted} TRX\n" .
            "🏦 <b>Wallet:</b> <code>{$withdrawal->wallet_address}</code>\n\n" .
            "🧾 <b>Reference:</b> {$withdrawal->reference}\n" .
            "📅 <b>Processed:</b> {$processedAt}";

        // Pass empty inline_keyboard to remove Approve/Reject buttons after processing
        $this->telegram->editMessageText($adminId, (int) $adminMsgId, $text, [
            'reply_markup' => json_encode(['inline_keyboard' => []]),
        ]);
    }

    public function notifyTelegramAdminOutcome(Withdrawal $withdrawal): void
    {
        $claimed = DB::transaction(function () use ($withdrawal): ?Withdrawal {
            $locked = Withdrawal::lockForUpdate()->find($withdrawal->id);
            if (!$locked || $locked->processing_source !== 'telegram_admin'
                || !in_array($locked->status, ['approved', 'rejected', 'failed', 'review_required'], true)) {
                return null;
            }

            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            $claimKey = 'telegram_admin_outcome_'.$locked->status;
            if (!empty($metadata[$claimKey])) return null;
            $metadata[$claimKey] = now()->toIso8601String();
            $locked->update(['metadata' => $metadata]);
            return $locked;
        });

        if (!$claimed) return;

        $successful = $claimed->status === 'approved';
        $title = $successful ? '✅ Withdrawal Successful' : '❌ Withdrawal Canceled';
        $status = ucfirst(str_replace('_', ' ', $claimed->status));
        $text =
            "<b>{$title}</b>\n\n" .
            "<b>Reference:</b> <code>".htmlspecialchars((string) $claimed->reference, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8')."</code>\n" .
            "<b>User ID:</b> {$claimed->telegram_id}\n" .
            "<b>Amount:</b> {$this->formatTrxAmount($claimed->net_amount)} TRX\n" .
            "<b>Status:</b> {$status}";

        if ($successful && $claimed->txid) {
            $text .= "\n<b>TXID:</b> <code>".htmlspecialchars((string) $claimed->txid, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8')."</code>";
        } elseif (!$successful && $claimed->failure_description) {
            $text .= "\n<b>Reason:</b> ".htmlspecialchars((string) $claimed->failure_description, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
        }

        $this->telegram->sendMessage((string) config('treasury.telegram_admin_id'), $text);
    }
}
