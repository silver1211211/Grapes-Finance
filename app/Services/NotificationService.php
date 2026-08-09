<?php

namespace App\Services;

use App\Models\Investment;
use App\Models\Deposit;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public function __construct(
        private TelegramService $telegram,
        private SettingsService $settings,
        private ReferralService $referral,
    ) {}

    // ── Public send methods ───────────────────────────────────────────────

    public function sendDepositNotification(Investment $investment, User $user): void
    {
        if (!$this->isDepositNotificationEnabled()) return;
        $channel = $this->getNotificationChannel();
        if (!$channel) return;
        $this->sendInvestmentChannelMessage(
            $investment,
            $channel,
            'deposit',
            $this->formatDepositNotification($investment, $user),
            $this->referral->getReferralLink($user),
        );
    }

    /**
     * Send the "GRAPES REINVESTED" channel message for an auto-investment created on deposit.
     * Does not use the notification_sent guard — that is already set by sendDepositNotification.
     * Relies on the webhook's credited flag for idempotency.
     */
    public function sendDepositAutoInvestNotification(Investment $investment, User $user): void
    {
        if (!$this->isDepositNotificationEnabled()) return;

        $channel = $this->getNotificationChannel();
        if (!$channel) return;

        $this->sendInvestmentChannelMessage($investment, $channel, 'deposit_auto_reinvest', $this->formatReinvestNotification($investment, $user), $this->referral->getReferralLink($user));
    }

    public function sendReinvestNotification(Investment $investment, User $user): void
    {
        if (!$this->isReinvestNotificationEnabled()) return;
        $channel = $this->getNotificationChannel();
        if (!$channel) return;
        $this->sendInvestmentChannelMessage($investment, $channel, 'reinvest', $this->formatReinvestNotification($investment, $user), $this->referral->getReferralLink($user));
    }

    public function sendWithdrawalNotification(Withdrawal $withdrawal, User $user): void
    {
        if (!$this->isWithdrawalNotificationEnabled()) return;

        $channel = $this->getNotificationChannel();
        if (!$channel) return;

        $claimed = DB::transaction(function () use ($withdrawal): ?Withdrawal {
            $locked = Withdrawal::lockForUpdate()->find($withdrawal->id);
            if (!$locked || $locked->status !== 'approved' || !$locked->confirmed_at || !$locked->txid) {
                return null;
            }

            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            if (!empty($metadata['channel_notification_sent_at']) || !empty($metadata['channel_notification_claimed_at'])) {
                return null;
            }

            $metadata['channel_notification_claimed_at'] = now()->toIso8601String();
            $locked->update(['metadata' => $metadata]);

            return $locked;
        });

        if (!$claimed) return;

        try {
            $text = $this->formatWithdrawalNotification($claimed, $user);
            $previewUrl = $this->referral->getReferralLink($user);
            $response = $this->telegram->sendMessage($channel, $text, $this->activeLinkPreview($previewUrl));

            if (!is_array($response) || !($response['ok'] ?? false)) {
                if (is_array($response)) {
                    $this->releaseWithdrawalChannelClaim($claimed->id);
                }
                throw new \RuntimeException('Telegram did not confirm the withdrawal channel post.');
            }

            DB::transaction(function () use ($claimed): void {
                $locked = Withdrawal::lockForUpdate()->find($claimed->id);
                if (!$locked) return;
                $metadata = is_array($locked->metadata) ? $locked->metadata : [];
                unset($metadata['channel_notification_claimed_at']);
                $metadata['channel_notification_sent_at'] = now()->toIso8601String();
                $locked->update(['metadata' => $metadata]);
            });
        } catch (\Throwable $e) {
            Log::warning("Channel withdrawal notification failed for withdrawal #{$claimed->id}: " . $e->getMessage());
            throw $e;
        }
    }

    private function sendInvestmentChannelMessage(Investment $investment, string $channel, string $kind, string $text, ?string $previewUrl = null): void
    {
        $claimed = DB::transaction(function () use ($investment, $kind): ?Investment {
            $locked = Investment::lockForUpdate()->find($investment->id);
            if (!$locked) return null;

            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            $sentKey = "channel_{$kind}_sent_at";
            $claimKey = "channel_{$kind}_claimed_at";
            if (!empty($metadata[$sentKey]) || !empty($metadata[$claimKey])) return null;

            // Preserve the legacy marker for deposit and manual-reinvestment
            // records that were delivered before per-message metadata existed.
            if ($kind !== 'deposit_auto_reinvest' && $locked->notification_sent) return null;

            $metadata[$claimKey] = now()->toIso8601String();
            $locked->update(['metadata' => $metadata]);
            return $locked;
        });

        if (!$claimed) return;

        $sentKey = "channel_{$kind}_sent_at";
        $claimKey = "channel_{$kind}_claimed_at";

        try {
            $response = $this->telegram->sendMessage($channel, $text, $this->activeLinkPreview($previewUrl));
            if (!is_array($response) || !($response['ok'] ?? false)) {
                if (is_array($response)) $this->releaseInvestmentChannelClaim($claimed->id, $claimKey);
                throw new \RuntimeException("Telegram did not confirm the {$kind} channel post.");
            }

            DB::transaction(function () use ($claimed, $kind, $sentKey, $claimKey): void {
                $locked = Investment::lockForUpdate()->find($claimed->id);
                if (!$locked) return;
                $metadata = is_array($locked->metadata) ? $locked->metadata : [];
                unset($metadata[$claimKey]);
                $metadata[$sentKey] = now()->toIso8601String();
                $updates = ['metadata' => $metadata];
                if ($kind !== 'deposit_auto_reinvest') {
                    $updates['notification_sent'] = true;
                    $updates['notification_sent_at'] = now();
                }
                $locked->update($updates);
            });
        } catch (\Throwable $e) {
            Log::warning("Channel {$kind} notification failed for investment #{$claimed->id}: " . $e->getMessage());
            throw $e;
        }
    }

    private function releaseInvestmentChannelClaim(int $investmentId, string $claimKey): void
    {
        DB::transaction(function () use ($investmentId, $claimKey): void {
            $locked = Investment::lockForUpdate()->find($investmentId);
            if (!$locked) return;
            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            unset($metadata[$claimKey]);
            $locked->update(['metadata' => $metadata]);
        });
    }

    private function releaseWithdrawalChannelClaim(int $withdrawalId): void
    {
        DB::transaction(function () use ($withdrawalId): void {
            $locked = Withdrawal::lockForUpdate()->find($withdrawalId);
            if (!$locked) return;
            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            unset($metadata['channel_notification_claimed_at']);
            $locked->update(['metadata' => $metadata]);
        });
    }

    // ── Format methods ────────────────────────────────────────────────────

    public function formatDepositNotification(Investment $investment, User $user): string
    {
        $depositId = data_get($investment->metadata, 'deposit_id');
        $deposit = $depositId ? Deposit::query()->find($depositId) : null;
        $realDepositAmount = (float) ($deposit?->amount ?? $investment->amount);
        $amount    = number_format($realDepositAmount, 2);
        $usdAmount = number_format($this->trxToUsd($realDepositAmount), 2);
        $link      = $this->referral->getReferralLink($user);
        $txidLine  = $this->transactionHashLine(
            $deposit?->blockchain_txid,
            $this->depositExplorerUrl($deposit),
        );

        $premium = $user->isPremium() ? "⭐ <b>PREMIUM MEMBER</b> 🎖\n" : '';
        return $premium .
            "🍇🍇🍇🍇🍇🍇🍇🍇\n<b>NEW GRAPES DEPOSIT</b>\n\n" .
            "<b>Grapes ID:</b> {$user->telegram_id}\n" .
            "<b>Tokens:</b> {$amount} TRX\n" .
            "<b>Amount:</b> \${$usdAmount} USD\n" .
            $txidLine . "\n" .
            "<b>Grapes Finance</b> - {$link}";
    }

    public function formatReinvestNotification(Investment $investment, User $user): string
    {
        $raw       = (float) $investment->amount;
        $amount    = number_format($raw, 2);
        $usdAmount = number_format($this->trxToUsd($raw), 2);
        $duration  = $this->durationText((int) $investment->duration_hours);
        $link      = $this->referral->getReferralLink($user);
        $emoji     = $this->reinvestEmoji($raw);

        $premium = $user->isPremium() ? "⭐ <b>PREMIUM MEMBER</b> 🎖\n" : '';
        return $premium .
            "{$emoji}\n<b>GRAPES REINVESTED</b>\n\n" .
            "<b>Grapes ID:</b> {$user->telegram_id}\n" .
            "<b>Tokens:</b> {$amount} TRX\n" .
            "<b>Amount:</b> \${$usdAmount} USD\n" .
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

    public function formatWithdrawalNotification(Withdrawal $withdrawal, User $user): string
    {
        $amount    = number_format((float) $withdrawal->amount, 2);
        $usdAmount = number_format($this->trxToUsd((float) $withdrawal->amount), 2);
        $link      = $this->referral->getReferralLink($user);
        $txidLine  = $this->transactionHashLine(
            $withdrawal->txid,
            $withdrawal->txid ? 'https://tronscan.org/#/transaction/'.rawurlencode((string) $withdrawal->txid) : null,
        );

        $premium = $user->isPremium() ? "⭐ <b>PREMIUM MEMBER</b> 🎖\n" : '';
        return $premium .
            "✅✅✅✅✅✅✅✅\n<b>NEW GRAPES WITHDRAWAL</b>\n\n" .
            "<b>Grapes ID:</b> {$user->telegram_id}\n" .
            "<b>Tokens:</b> {$amount} TRX\n" .
            "<b>Amount:</b> \${$usdAmount} USD\n" .
            $txidLine . "\n" .
            "<b>Grapes Finance</b> - {$link}";
    }

    private function transactionHashLine(?string $txid, ?string $explorerUrl): string
    {
        $txid = trim((string) $txid);
        if ($txid === '') return '';
        $safeTxid = htmlspecialchars($txid, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if (!$explorerUrl) return "<b>Blockchain TxID:</b> <code>{$safeTxid}</code>\n";
        $safeUrl = htmlspecialchars($explorerUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return "<b>Blockchain TxID:</b> <a href=\"{$safeUrl}\">{$safeTxid}</a>\n";
    }

    private function depositExplorerUrl(?Deposit $deposit): ?string
    {
        $txid = trim((string) $deposit?->blockchain_txid);
        if ($txid === '') return null;

        $network = strtolower(trim((string) (
            data_get($deposit?->metadata, 'network')
            ?: data_get($deposit?->oxapay_raw_response, 'data.network')
            ?: data_get($deposit?->oxapay_raw_response, 'network')
        )));
        $encoded = rawurlencode($txid);

        return match (true) {
            str_contains($network, 'binance'), $network === 'bsc' => "https://bscscan.com/tx/{$encoded}",
            str_contains($network, 'ethereum'), $network === 'erc20' => "https://etherscan.io/tx/{$encoded}",
            str_contains($network, 'polygon') => "https://polygonscan.com/tx/{$encoded}",
            str_contains($network, 'tron'), $network === 'trc20' => "https://tronscan.org/#/transaction/{$encoded}",
            str_contains($network, 'bitcoin cash') => "https://blockchair.com/bitcoin-cash/transaction/{$encoded}",
            $network === 'bitcoin' => "https://mempool.space/tx/{$encoded}",
            str_contains($network, 'dogecoin') => "https://dogechain.info/tx/{$encoded}",
            str_contains($network, 'litecoin') => "https://blockchair.com/litecoin/transaction/{$encoded}",
            str_contains($network, 'solana') => "https://solscan.io/tx/{$encoded}",
            str_contains($network, 'open network'), $network === 'ton' => "https://tonscan.org/tx/{$encoded}",
            str_contains($network, 'monero') => "https://xmrchain.net/tx/{$encoded}",
            str_contains($network, 'xrpl'), str_contains($network, 'xrp') => "https://xrpscan.com/tx/{$encoded}",
            default => null,
        };
    }

    private function activeLinkPreview(?string $url): array
    {
        if (!$url) return [];
        return ['link_preview_options' => [
            'is_disabled' => false,
            'prefer_large_media' => false,
            'show_above_text' => false,
            'url' => $url,
        ]];
    }

    // ── Settings helpers ──────────────────────────────────────────────────

    public function getNotificationChannel(): ?string
    {
        $channel = trim((string) $this->settings->get('notification_channel_username', ''));
        return $channel !== '' ? $channel : null;
    }

    public function isDepositNotificationEnabled(): bool
    {
        return $this->settings->get('deposit_notifications_enabled', 'yes') === 'yes';
    }

    public function isReinvestNotificationEnabled(): bool
    {
        return $this->settings->get('reinvest_notifications_enabled', 'yes') === 'yes';
    }

    public function isWithdrawalNotificationEnabled(): bool
    {
        return $this->settings->get('withdrawal_notifications_enabled', 'yes') === 'yes';
    }

    // ── TRX price helper ──────────────────────────────────────────────────

    private function trxToUsd(float $trx): float
    {
        $rate = (float) $this->settings->get('trx_usd_rate', '0');
        return $trx * $rate;
    }

    private function durationText(int $hours): string
    {
        if ($hours < 24) {
            return "{$hours} hour" . ($hours !== 1 ? 's' : '');
        }
        $days = $hours / 24;
        $whole = (int) $days;
        return ($days === (float) $whole)
            ? "{$whole} day" . ($whole !== 1 ? 's' : '')
            : number_format($days, 1) . ' days';
    }
}
