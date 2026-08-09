<?php

namespace App\Services;

use App\Models\DemoActivityLog;
use App\Models\DemoBlockchainMatchWindow;
use App\Models\DemoFakeUser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class DemoActivityService
{
    private const DEMO_AMOUNT_CAPS = [
        'deposit' => 99.99,
        'reinvest' => 199.99,
        'withdrawal' => 499.99,
    ];

    public function __construct(
        private TelegramService $telegram,
        private SettingsService $settings,
        private DemoTronTransferService $tronTransfers,
    ) {}

    // ── Settings ──────────────────────────────────────────────────────────

    public function getSettings(): array
    {
        return [
            'enabled'                   => $this->settings->get('demo_activity_enabled', 'inactive'),
            'deposit_enabled'           => $this->settings->get('fake_deposit_enabled', 'inactive'),
            'withdrawal_enabled'        => $this->settings->get('fake_withdrawal_enabled', 'inactive'),
            'reinvest_enabled'          => $this->settings->get('fake_reinvest_enabled', 'inactive'),
            // Per-type schedule
            'deposit_posts_per_day'     => (int) $this->settings->get('deposit_posts_per_day', 10),
            'deposit_interval_type'     => $this->settings->get('deposit_interval_type', 'minutes'),
            'deposit_interval_value'    => (float) $this->settings->get('deposit_interval_value', 5),
            'withdrawal_posts_per_day'  => (int) $this->settings->get('withdrawal_posts_per_day', 10),
            'withdrawal_interval_type'  => $this->settings->get('withdrawal_interval_type', 'minutes'),
            'withdrawal_interval_value' => (float) $this->settings->get('withdrawal_interval_value', 5),
            'reinvest_posts_per_day'    => (int) $this->settings->get('reinvest_posts_per_day', 10),
            'reinvest_interval_type'    => $this->settings->get('reinvest_interval_type', 'minutes'),
            'reinvest_interval_value'   => (float) $this->settings->get('reinvest_interval_value', 5),
            // Amount ranges
            'deposit_min'               => (float) $this->settings->get('fake_deposit_min_amount', 10),
            'deposit_max'               => (float) $this->settings->get('fake_deposit_max_amount', 1000),
            'withdrawal_min'            => (float) $this->settings->get('fake_withdrawal_min_amount', 10),
            'withdrawal_max'            => (float) $this->settings->get('fake_withdrawal_max_amount', 1000),
            'reinvest_min'              => (float) $this->settings->get('fake_reinvest_min_amount', 1),
            'reinvest_max'              => (float) $this->settings->get('fake_reinvest_max_amount', 300),
            'currency'                  => $this->settings->get('demo_currency', 'TRX'),
            'trx_usd_rate'              => (float) $this->settings->get('trx_usd_rate', 0),
        ];
    }

    // ── Timing / limit checks ─────────────────────────────────────────────

    public function canSendNow(): array
    {
        $cfg = $this->getSettings();

        if ($cfg['enabled'] !== 'active') {
            Log::debug('[demo-activity] canSendNow: master switch is inactive');
            return ['can' => false, 'reason' => 'Demo activity is disabled.'];
        }

        if (!$this->getChannel()) {
            Log::debug('[demo-activity] canSendNow: notification channel not configured');
            return ['can' => false, 'reason' => 'Notification channel not configured.'];
        }

        $anyEnabled = $cfg['deposit_enabled'] === 'active'
            || $cfg['withdrawal_enabled'] === 'active'
            || $cfg['reinvest_enabled'] === 'active';

        if (!$anyEnabled) {
            Log::debug('[demo-activity] canSendNow: no type is enabled');
            return ['can' => false, 'reason' => 'No fake activity type is enabled.'];
        }

        if (DemoFakeUser::count() === 0) {
            Log::debug('[demo-activity] canSendNow: no fake users');
            return ['can' => false, 'reason' => 'No fake users added yet.'];
        }

        foreach (['deposit', 'withdrawal', 'reinvest'] as $type) {
            if ($cfg["{$type}_enabled"] === 'active' && $this->canSendTypeNow($type, $cfg)['can']) {
                return ['can' => true, 'reason' => 'Ready to send.'];
            }
        }

        return ['can' => false, 'reason' => 'All active types are on cooldown or at daily limit.'];
    }

    public function canSendTypeNow(string $type, ?array $cfg = null): array
    {
        $cfg ??= $this->getSettings();

        if ($cfg['enabled'] !== 'active') {
            return ['can' => false, 'reason' => 'Demo activity disabled'];
        }

        if (($cfg["{$type}_enabled"] ?? 'inactive') !== 'active') {
            return ['can' => false, 'reason' => 'Type disabled'];
        }

        $postsPerDay   = (int) $cfg["{$type}_posts_per_day"];
        $intervalType  = $cfg["{$type}_interval_type"];
        $intervalValue = (float) $cfg["{$type}_interval_value"];

        $todayCount = $this->getTodayTypeAutoCount($type);
        if ($todayCount >= $postsPerDay) {
            Log::debug("[demo-activity] {$type}: daily limit reached ({$todayCount}/{$postsPerDay})");
            return ['can' => false, 'reason' => "Daily limit reached ({$todayCount}/{$postsPerDay})"];
        }

        $lastSent = $this->getLastTypeSentTime($type);
        if ($lastSent) {
            $nextSendAt = $lastSent->copy()->addSeconds($this->intervalSeconds($intervalType, $intervalValue));
            Log::debug("[demo-activity] {$type}: lastSent={$lastSent} nextSendAt={$nextSendAt} overdue=" . ($nextSendAt->isPast() ? 'yes' : 'no'));
            if ($nextSendAt->isFuture()) {
                return ['can' => false, 'reason' => 'Next in ' . $nextSendAt->diffForHumans(syntax: Carbon::DIFF_RELATIVE_TO_NOW)];
            }
        }

        return ['can' => true, 'reason' => 'Ready'];
    }

    public function sendDueAuto(): array
    {
        $cfg = $this->getSettings();
        $results = [];

        foreach (['deposit', 'withdrawal', 'reinvest'] as $type) {
            $check = $this->canSendTypeNow($type, $cfg);

            if (!$check['can']) {
                $results[$type] = ['success' => false, 'message' => $check['reason'], 'skipped' => true];
                continue;
            }

            $results[$type] = match ($type) {
                'deposit'    => $this->sendFakeDeposit('auto'),
                'withdrawal' => $this->sendFakeWithdrawal('auto'),
                'reinvest'   => $this->sendFakeReinvest('auto'),
            };
        }

        return $results;
    }

    public function resetTypeNextSend(string $type): array
    {
        return match ($type) {
            'deposit'    => $this->sendFakeDeposit('auto'),
            'withdrawal' => $this->sendFakeWithdrawal('auto'),
            'reinvest'   => $this->sendFakeReinvest('auto'),
            default      => ['success' => false, 'message' => 'Invalid type.'],
        };
    }

    public function getTodayAutoCount(): int
    {
        return DemoActivityLog::whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
            ->where('sent_by', 'auto')
            ->where('status', 'sent')
            ->count();
    }

    public function getTodayTypeAutoCount(string $type): int
    {
        return DemoActivityLog::whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
            ->where('sent_by', 'auto')
            ->where('type', $type)
            ->where('status', 'sent')
            ->count();
    }

    public function getLastAutoSentTime(): ?Carbon
    {
        $log = DemoActivityLog::where('sent_by', 'auto')
            ->where('status', 'sent')
            ->latest()
            ->first();

        return $log ? Carbon::parse($log->created_at) : null;
    }

    public function getLastTypeSentTime(string $type): ?Carbon
    {
        $log = DemoActivityLog::where('sent_by', 'auto')
            ->where('type', $type)
            ->where('status', 'sent')
            ->latest()
            ->first();

        return $log ? Carbon::parse($log->created_at) : null;
    }

    public function getTypeScheduleState(string $type, ?array $cfg = null): array
    {
        $cfg ??= $this->getSettings();

        $masterEnabled = $cfg['enabled'] === 'active';
        $typeEnabled   = ($cfg["{$type}_enabled"] ?? 'inactive') === 'active';
        $postsPerDay   = (int) $cfg["{$type}_posts_per_day"];
        $intervalType  = $cfg["{$type}_interval_type"];
        $intervalValue = (float) $cfg["{$type}_interval_value"];

        $gapSeconds = $this->intervalSeconds($intervalType, $intervalValue);

        $sentToday  = $this->getTodayTypeAutoCount($type);
        $lastSent   = $this->getLastTypeSentTime($type);
        $nextSendAt = $lastSent ? $lastSent->copy()->addSeconds($gapSeconds) : null;

        $check = $this->canSendTypeNow($type, $cfg);

        return [
            'type'           => $type,
            'enabled'        => $masterEnabled && $typeEnabled,
            'interval_type'  => $intervalType,
            'interval_value' => $intervalValue,
            'gap_seconds'    => $gapSeconds,
            'daily_limit'    => $postsPerDay,
            'sent_today'     => $sentToday,
            'limit_reached'  => $sentToday >= $postsPerDay,
            'last_sent_at'   => $lastSent,
            'next_send_at'   => $nextSendAt,
            'can'            => $check['can'],
            'reason'         => $check['reason'],
        ];
    }

    public function intervalSeconds(string $intervalType, float $intervalValue): int
    {
        $multiplier = match ($intervalType) {
            'hourly' => 3600,
            'daily' => 86400,
            default => 60,
        };

        return max(1, (int) round($intervalValue * $multiplier, 0, PHP_ROUND_HALF_UP));
    }

    // ── Public send methods ───────────────────────────────────────────────

    public function sendRandom(string $sentBy = 'auto'): array
    {
        $cfg        = $this->getSettings();
        $readyTypes = [];

        foreach (['deposit', 'withdrawal', 'reinvest'] as $type) {
            if ($cfg["{$type}_enabled"] === 'active' && $this->canSendTypeNow($type, $cfg)['can']) {
                $readyTypes[] = $type;
            }
        }

        if (empty($readyTypes)) {
            return ['success' => false, 'message' => 'No activity type is ready to send right now.'];
        }

        return match ($readyTypes[array_rand($readyTypes)]) {
            'deposit'    => $this->sendFakeDeposit($sentBy),
            'withdrawal' => $this->sendFakeWithdrawal($sentBy),
            'reinvest'   => $this->sendFakeReinvest($sentBy),
        };
    }

    public function sendFakeDeposit(string $sentBy = 'auto'): array
    {
        $cfg      = $this->getSettings();
        $channel  = $this->getChannel();
        $fakeUser = $this->getRandomFakeUser();

        if (!$channel)   return ['success' => false, 'message' => 'Notification channel not configured.'];
        if (!$fakeUser)  return ['success' => false, 'message' => 'No fake users configured.'];

        $window = $this->blockchainMatchWindow('deposit', $cfg);
        if (now()->lt($window->target_at)) return ['success' => false, 'message' => 'Waiting for the demo deposit target time.', 'skipped' => true];

        $transfer = $this->tronTransfers->claim('deposit', $cfg['deposit_min'], $cfg['deposit_max'], $window->target_at, $window->closes_at);
        if (!$transfer && now()->gte($window->closes_at)) $this->advanceBlockchainMatchWindow($window, 'deposit', $cfg);
        if (!$transfer) return ['success' => false, 'message' => 'Waiting for a new TRON deposit-range transaction.', 'skipped' => true];

        $amount = (float) $transfer->amount;
        $usd    = round($amount * $cfg['trx_usd_rate'], 2);

        $referralLink = $this->demoReferralLink($fakeUser);
        $text = $this->formatDepositMessage($fakeUser->grapes_id, $amount, $usd, $referralLink, $transfer->txid);

        $result = $this->sendToChannel(
            'deposit', $channel,
            $fakeUser->grapes_id, $referralLink,
            $amount, $usd, $cfg['currency'], null, $text, $sentBy, $transfer, $window->target_at
        );

        if (!$result['success']) $this->tronTransfers->release($transfer, 'deposit');
        else $window->delete();

        if ($result['success']) {
            // A deposit and its automatic reinvestment are one paired event:
            // same user, same TRX amount, same USD value and same referral link.
            $reinvestAmount = $amount;
            $reinvestUsd = $usd;
            $duration = $this->durationFromAmount($reinvestAmount);
            $reinvestText = $this->formatReinvestMessage($fakeUser->grapes_id, $reinvestAmount, $reinvestUsd, $referralLink, $duration);
            $this->sendToChannel(
                'reinvest', $channel,
                $fakeUser->grapes_id, $referralLink,
                $reinvestAmount, $reinvestUsd, $cfg['currency'], $duration, $reinvestText, $sentBy.'_deposit_pair'
            );
        }

        return $result;
    }

    public function sendFakeWithdrawal(string $sentBy = 'auto'): array
    {
        $cfg      = $this->getSettings();
        $channel  = $this->getChannel();
        $fakeUser = $this->getRandomFakeUser();

        if (!$channel)   return ['success' => false, 'message' => 'Notification channel not configured.'];
        if (!$fakeUser)  return ['success' => false, 'message' => 'No fake users configured.'];

        $window = $this->blockchainMatchWindow('withdrawal', $cfg);
        if (now()->lt($window->target_at)) return ['success' => false, 'message' => 'Waiting for the demo withdrawal target time.', 'skipped' => true];

        $transfer = $this->tronTransfers->claim('withdrawal', $cfg['withdrawal_min'], $cfg['withdrawal_max'], $window->target_at, $window->closes_at);
        if (!$transfer && now()->gte($window->closes_at)) $this->advanceBlockchainMatchWindow($window, 'withdrawal', $cfg);
        if (!$transfer) return ['success' => false, 'message' => 'Waiting for a new TRON withdrawal-range transaction.', 'skipped' => true];

        $amount = (float) $transfer->amount;
        $usd    = round($amount * $cfg['trx_usd_rate'], 2);

        $referralLink = $this->demoReferralLink($fakeUser);
        $text = $this->formatWithdrawalMessage($fakeUser->grapes_id, $amount, $usd, $referralLink, $transfer->txid);

        $result = $this->sendToChannel(
            'withdrawal', $channel,
            $fakeUser->grapes_id, $referralLink,
            $amount, $usd, $cfg['currency'], null, $text, $sentBy, $transfer, $window->target_at
        );
        if (!$result['success']) $this->tronTransfers->release($transfer, 'withdrawal');
        else $window->delete();
        return $result;
    }

    public function sendFakeReinvest(string $sentBy = 'auto'): array
    {
        $cfg      = $this->getSettings();
        $channel  = $this->getChannel();
        $fakeUser = $this->getRandomFakeUser();

        if (!$channel)   return ['success' => false, 'message' => 'Notification channel not configured.'];
        if (!$fakeUser)  return ['success' => false, 'message' => 'No fake users configured.'];

        $amount   = $this->regulatedDemoAmount('reinvest', $cfg['reinvest_min'], $cfg['reinvest_max']);
        $usd      = round($amount * $cfg['trx_usd_rate'], 2);
        $duration = $this->durationFromAmount($amount);

        $referralLink = $this->demoReferralLink($fakeUser);
        $text = $this->formatReinvestMessage($fakeUser->grapes_id, $amount, $usd, $referralLink, $duration);

        return $this->sendToChannel(
            'reinvest', $channel,
            $fakeUser->grapes_id, $referralLink,
            $amount, $usd, $cfg['currency'], $duration, $text, $sentBy
        );
    }

    // ── Message formatters ────────────────────────────────────────────────

    public function formatDepositMessage(
        string $grapeId,
        float  $amount,
        float  $usd,
        string $link,
        ?string $txid = null,
    ): string {
        $amtFmt = $this->formatAmount($amount);
        $usdFmt = number_format($usd, 2);

        return
            "🍇🍇🍇🍇🍇🍇🍇🍇\n<b>NEW GRAPES DEPOSIT</b>\n\n" .
            "<b>Grapes ID:</b> {$grapeId}\n" .
            "<b>Tokens:</b> {$amtFmt} TRX\n" .
            "<b>Amount:</b> \${$usdFmt} USD\n" .
            $this->transactionHashLine($txid) . "\n" .
            "<b>Grapes Finance</b> - {$link}";
    }

    public function formatWithdrawalMessage(
        string $grapeId,
        float  $amount,
        float  $usd,
        string $link,
        ?string $txid = null,
    ): string {
        $amtFmt = $this->formatAmount($amount);
        $usdFmt = number_format($usd, 2);

        return
            "✅✅✅✅✅✅✅✅\n<b>NEW GRAPES WITHDRAWAL</b>\n\n" .
            "<b>Grapes ID:</b> {$grapeId}\n" .
            "<b>Tokens:</b> {$amtFmt} TRX\n" .
            "<b>Amount:</b> \${$usdFmt} USD\n" .
            $this->transactionHashLine($txid) . "\n" .
            "<b>Grapes Finance</b> - {$link}";
    }

    public function formatReinvestMessage(
        string $grapeId,
        float  $amount,
        float  $usd,
        string $link,
        string $duration = '1 hour',
    ): string {
        $amtFmt = $this->formatAmount($amount);
        $usdFmt = number_format($usd, 2);
        $emoji  = $this->reinvestEmoji($amount);

        return
            "{$emoji}\n<b>GRAPES REINVESTED</b>\n\n" .
            "<b>Grapes ID:</b> {$grapeId}\n" .
            "<b>Tokens:</b> {$amtFmt} TRX\n" .
            "<b>Amount:</b> \${$usdFmt} USD\n" .
            "<b>Duration:</b> {$duration}\n\n" .
            "<b>Grapes Finance</b> - {$link}";
    }

    private function reinvestEmoji(float $amount): string
    {
        return match (true) {
            $amount >= 2000 => '🍇🍇🍇🍇🍇🍇🍇🍇',
            $amount >= 800  => '🍾🍾🍾🍾🍾🍾🍾🍾',
            $amount >= 300  => '🥤🥤🥤🥤🥤🥤🥤🥤',
            default         => '🍷🍷🍷🍷🍷🍷🍷🍷',
        };
    }

    private function transactionHashLine(?string $txid): string
    {
        if (!$txid) return '';
        $safeTxid = htmlspecialchars($txid, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return "<b>Blockchain TxID:</b> <a href=\"https://tronscan.org/#/transaction/{$safeTxid}\">{$safeTxid}</a>\n";
    }

    private function blockchainMatchWindow(string $type, array $cfg): DemoBlockchainMatchWindow
    {
        $existing = DemoBlockchainMatchWindow::query()->where('type', $type)->first();
        if ($existing) return $existing;

        $lastSent = $this->getLastTypeSentTime($type);
        $scheduled = $lastSent
            ? $lastSent->copy()->addSeconds($this->intervalSeconds($cfg["{$type}_interval_type"], (float) $cfg["{$type}_interval_value"]))
            : now();
        if ($scheduled->isPast()) $scheduled = now();

        return DemoBlockchainMatchWindow::query()->create([
            'type' => $type,
            'target_at' => $scheduled,
            'closes_at' => $scheduled->copy()->addSeconds(10),
        ]);
    }

    private function advanceBlockchainMatchWindow(DemoBlockchainMatchWindow $window, string $type, array $cfg): void
    {
        $gap = $this->intervalSeconds($cfg["{$type}_interval_type"], (float) $cfg["{$type}_interval_value"]);
        $next = $window->target_at->copy()->addSeconds($gap);
        while ($next->copy()->addSeconds(10)->isPast()) $next->addSeconds($gap);
        $window->update(['target_at' => $next, 'closes_at' => $next->copy()->addSeconds(10)]);
    }

    private function durationFromAmount(float $amount): string
    {
        return match (true) {
            $amount >= 2000 => '1 hour',
            $amount >= 800  => '3 hours',
            $amount >= 300  => '6 hours',
            default         => '12 hours',
        };
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    public function getChannel(): ?string
    {
        $ch = trim((string) $this->settings->get('notification_channel_username', ''));
        if ($ch === '') {
            return null;
        }

        if (str_starts_with($ch, '@') || str_starts_with($ch, '-') || is_numeric($ch)) {
            return $ch;
        }

        return '@' . $ch;
    }

    public function getRandomFakeUser(): ?DemoFakeUser
    {
        $count = DemoFakeUser::count();
        if ($count === 0) return null;
        return DemoFakeUser::skip(random_int(0, $count - 1))->first();
    }

    private function demoReferralLink(DemoFakeUser $fakeUser): string
    {
        return DemoFakeUser::buildReferralLink($fakeUser->ensureReferralCode());
    }

    // ── Private helpers ───────────────────────────────────────────────────

    private function sendToChannel(
        string  $type,
        string  $channel,
        string  $grapeId,
        string  $link,
        float   $amount,
        float   $usd,
        string  $currency,
        ?string $duration,
        string  $text,
        string  $sentBy,
        ?\App\Models\DemoBlockchainTransfer $transfer = null,
        ?Carbon $scheduledAt = null,
    ): array {
        $baseLog = [
            'type'               => $type,
            'fake_grapes_id'     => $grapeId,
            'fake_referral_link' => $link,
            'amount'             => $amount,
            'usd_amount'         => $usd,
            'currency'           => $currency,
            'duration_text'      => $duration,
            'channel'            => $channel,
            'sent_by'            => $sentBy,
            'blockchain_txid'     => $transfer?->txid,
            'blockchain_from_address' => $transfer?->from_address,
            'blockchain_to_address'   => $transfer?->to_address,
            'blockchain_transaction_at' => $transfer?->block_timestamp,
            'scheduled_post_at' => $scheduledAt,
        ];

        try {
            $response = $this->telegram->sendMessage($channel, $text, [
                'link_preview_options' => [
                    'is_disabled'        => false,
                    'prefer_large_media' => false,
                    'show_above_text'    => false,
                    'url'                => $link,
                ],
            ]);

            if (!is_array($response) || !($response['ok'] ?? false)) {
                $error = $response['description'] ?? 'No successful response from Telegram.';

                DemoActivityLog::create(array_merge($baseLog, [
                    'status'        => 'failed',
                    'error_message' => $error,
                ]));

                Log::warning("Demo activity failed: {$type} | {$error}");

                return ['success' => false, 'message' => 'Send failed: ' . $error];
            }

            $msgId    = $response['result']['message_id'] ?? null;

            DemoActivityLog::create(array_merge($baseLog, [
                'telegram_message_id' => $msgId,
                'status'              => 'sent',
            ]));

            Log::info("Demo activity sent: {$type} | {$grapeId} | {$amount} {$currency} | sentBy={$sentBy}");

            return ['success' => true, 'message' => "Demo {$type} sent successfully."];
        } catch (\Throwable $e) {
            DemoActivityLog::create(array_merge($baseLog, [
                'status'             => 'failed',
                'error_message'      => $e->getMessage(),
            ]));

            Log::warning("Demo activity failed: {$type} | " . $e->getMessage());

            return ['success' => false, 'message' => 'Send failed: ' . $e->getMessage()];
        }
    }

    private function regulatedDemoAmount(string $type, float $configuredMin, float $configuredMax): float
    {
        $lastAmount = DemoActivityLog::where('status', 'sent')->latest('id')->value('amount');

        return $this->generateRegulatedAmount(
            $type,
            $configuredMin,
            $configuredMax,
            $lastAmount === null ? null : (float) $lastAmount,
        );
    }

    public function generateRegulatedAmount(
        string $type,
        float $configuredMin,
        float $configuredMax,
        ?float $lastAmount = null,
        ?bool $forceSpike = null,
    ): float {
        $softCapCents = (int) round((self::DEMO_AMOUNT_CAPS[$type] ?? 99.99) * 100);
        $minCents = (int) ceil(max(0.01, $configuredMin) * 100);
        $maxCents = (int) floor(max(0.01, $configuredMax) * 100);
        $lastCents = $lastAmount === null ? null : (int) round($lastAmount * 100);

        if ($maxCents < $minCents) {
            throw new \RuntimeException("The Admin {$type} minimum is greater than its maximum.");
        }

        $normalRanges = $this->validAmountRanges([
            [$minCents, min(4000, $maxCents, $softCapCents)],
            [max(9000, $minCents), min($maxCents, $softCapCents)],
        ], $lastCents);
        $spikeRanges = $this->validAmountRanges([
            [max($softCapCents + 1, $minCents), $maxCents],
        ], $lastCents);

        $useSpike = $forceSpike ?? (random_int(1, 1000) <= 80);
        $ranges = $useSpike && $spikeRanges !== [] ? $spikeRanges : $normalRanges;
        if ($ranges === []) {
            $ranges = $spikeRanges;
        }

        if ($ranges === []) {
            throw new \RuntimeException("The Admin {$type} range cannot provide a 50 TRX gap from the previous demo amount.");
        }

        return $this->randomAmountFromRanges($ranges) / 100;
    }

    private function validAmountRanges(array $ranges, ?int $lastCents): array
    {
        $valid = [];
        foreach ($ranges as [$start, $end]) {
            if ($start > $end) continue;

            if ($lastCents === null) {
                $valid[] = [$start, $end];
                continue;
            }

            $belowEnd = min($end, $lastCents - 5000);
            if ($start <= $belowEnd) $valid[] = [$start, $belowEnd];

            $aboveStart = max($start, $lastCents + 5000);
            if ($aboveStart <= $end) $valid[] = [$aboveStart, $end];
        }

        return $valid;
    }

    private function randomAmountFromRanges(array $ranges): int
    {
        $total = array_sum(array_map(
            fn (array $range): int => $range[1] - $range[0] + 1,
            $ranges,
        ));
        $position = random_int(1, $total);

        foreach ($ranges as [$start, $end]) {
            $size = $end - $start + 1;
            if ($position <= $size) return $start + $position - 1;
            $position -= $size;
        }

        throw new \LogicException('Unable to choose a regulated demo amount.');
    }

    private function formatAmount(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 8, '.', ''), '0'), '.');
    }
}
