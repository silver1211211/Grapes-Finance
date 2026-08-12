<?php

namespace App\Services;

use App\Models\AdminRedPacketTask;
use App\Models\BotState;
use App\Models\Deposit;
use App\Models\DailyQuestProgress;
use App\Models\Referral;
use App\Models\User;
use App\Models\Investment;
use App\Models\InvestmentBoostReferral;
use App\Models\RedPacket;
use App\Models\RedPacketBatch;
use App\Models\RedPacketClaim;
use App\Models\Transaction;
use App\Models\Withdrawal;
use App\Models\PremiumPayment;
use App\Models\PiggyBankPayment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use App\Support\TronAddress;
use App\Jobs\ProcessWithdrawalJob;
use App\Jobs\SendWithdrawalAdminNotificationJob;
use Illuminate\Support\Facades\Hash;

class BotService
{
    public function __construct(
        private TelegramService $telegram,
        private UserService $userService,
        private ReferralService $referralService,
        private InvestmentService $investmentService,
        private SettingsService $settings,
        private OxaPayService $oxaPay,
        private WithdrawalService $withdrawalService,
    ) {}

    private function support(): SupportService
    {
        return app(SupportService::class);
    }

    private function quests(): \App\Services\DailyQuestService
    {
        return app(\App\Services\DailyQuestService::class);
    }

    private function redPackets(): \App\Services\RedPacketService
    {
        return app(\App\Services\RedPacketService::class);
    }

    // ─── Entry point ──────────────────────────────────────────────────────

    public function handleUpdate(array $update): void
    {
        $start = microtime(true);

        try {
            if (isset($update['my_chat_member'])) {
                $this->handleBotAccessUpdate($update['my_chat_member']);
            } elseif (isset($update['callback_query'])) {
                $this->handleCallbackQuery($update['callback_query']);
            } elseif (isset($update['message'])) {
                $this->handleMessage($update['message']);
            }
        } catch (\Throwable $e) {
            Log::error('Bot update error: ' . $e->getMessage(), [
                'class' => get_class($e),
                'file'  => $e->getFile() . ':' . $e->getLine(),
            ]);
        }

        $elapsed = round((microtime(true) - $start) * 1000, 2);
        Log::info("Webhook processed in {$elapsed}ms");
    }

    // ─── Message handler ──────────────────────────────────────────────────

    private function handleBotAccessUpdate(array $memberUpdate): void
    {
        if (($memberUpdate['chat']['type'] ?? null) !== 'private') return;

        $telegramId = (string) ($memberUpdate['chat']['id'] ?? '');
        $memberStatus = (string) ($memberUpdate['new_chat_member']['status'] ?? '');
        if ($telegramId === '' || $memberStatus === '') return;

        User::where('telegram_id', $telegramId)->update([
            'bot_access_status' => in_array($memberStatus, ['kicked', 'left'], true) ? 'blocked' : 'active',
            'bot_access_checked_at' => now(),
        ]);
    }

    public function handleMessage(array $message): void
    {
        if (!isset($message['from'], $message['chat'])) {
            return;
        }

        $telegramUser = $message['from'];
        $chatId       = (int) $message['chat']['id'];
        $text         = trim($message['text'] ?? '');

        // Extract referral code from /start {code}
        $referralCode = null;
        if (str_starts_with($text, '/start')) {
            $parts        = explode(' ', $text, 2);
            $referralCode = isset($parts[1]) ? trim($parts[1]) : null;
        }

        $user = $this->userService->registerOrUpdateTelegramUser($telegramUser);
        if ($user->bot_access_status !== 'active') {
            $user->update(['bot_access_status' => 'active', 'bot_access_checked_at' => now()]);
        }

        // For brand-new users with a referral code: store pending referral and notify the referrer
        if ($referralCode && $user->wasRecentlyCreated) {
            $boost = app(InvestmentBoostService::class)->parseCode($referralCode);
            $referrer = $boost
                ? $this->referralService->storePendingReferral($user, $boost['owner']->referral_code)
                : $this->referralService->storePendingReferral($user, $referralCode);
            if ($boost && $referrer) {
                app(InvestmentBoostService::class)->registerPending($user, $boost['investment'], $boost['owner']);
            }
            if ($referrer) {
                $this->telegram->sendMessage(
                    (int) $referrer->telegram_id,
                    "⚠️ <b>New user clicked your link!</b> They are <u>not yet counted</u> as your referral until they join the required channel(s). Please remind them to complete registration by joining the channel(s)."
                );
            }
        }

        if ($user->isBanned()) {
            $this->telegram->sendMessage($chatId, '🚫 Your account has been banned. Contact support if you think this is a mistake.');
            return;
        }

        if (str_starts_with($text, '/start')) {
            $this->clearUserState((string) $user->telegram_id);
            // Deep-link: /start rp_{token} — personal red packet share link
            if ($referralCode && str_starts_with($referralCode, 'rp_')) {
                $token = substr($referralCode, 3);
                if ($token !== '') {
                    $this->handleClaimRedPacketByToken($user, $chatId, $token);
                    return;
                }
            }
            // Deep-link: /start claim_art_{id} — Admin Red Packet Task claim
            if ($referralCode && str_starts_with($referralCode, 'claim_art_')) {
                $taskId = (int) substr($referralCode, strlen('claim_art_'));
                if ($taskId > 0) {
                    $this->handleClaimAdminRedPacketTask($user, $chatId, $taskId);
                    return;
                }
            }
            // Deep-link: /start claim_rp_{id}  — legacy community red packet link
            if ($referralCode && str_starts_with($referralCode, 'claim_rp_')) {
                $packetId = (int) substr($referralCode, strlen('claim_rp_'));
                if ($packetId > 0) {
                    $this->handleClaimRedPacketByDeepLink($user, $chatId, $packetId);
                    return;
                }
            }
            $this->handleStart($user, $chatId);
            return;
        }

        if ($text === '/tips') {
            $this->clearUserState((string) $user->telegram_id);
            $this->handleTips($chatId);
            return;
        }

        // /validate is a security command — always available without channel gate
        if ($text === '/validate') {
            $this->clearUserState((string) $user->telegram_id);
            $this->handleValidate($chatId);
            return;
        }

        // Back navigation is global: it must escape every submenu/state immediately,
        // even if Telegram supplies harmless Unicode spacing or formatting marks.
        if ($this->isBackCommand($text)) {
            $this->clearUserState((string) $user->telegram_id);
            $this->handleBack($chatId);
            return;
        }

        // "✅ Joined" is the bottom-keyboard join verification button — handle before channel gate
        if ($text === '✅ Joined') {
            $this->handleJoinedButton($user, $chatId);
            return;
        }

        // Admin always bypasses the channel gate (needed for support reply flow)
        $adminTgId = $this->settings->get('support_admin_telegram_id', '');
        $isAdmin   = !empty($adminTgId) && (string) $user->telegram_id === $adminTgId;

        // Every other action requires channel membership
        if (!$isAdmin && !$user->channel_joined) {
            $this->sendJoinPrompt($chatId);
            return;
        }

        if (in_array($text, ['⬅️ Previous', 'Next ➡️'], true)) {
            $direction = $text === 'Next ➡️' ? 1 : -1;
            $context = (string) cache()->get("pagination_context_{$chatId}", 'boost');
            if ($context === 'lucky_tickets') {
                $page = (int) cache()->get("lucky_tickets_page_{$chatId}", 1);
                $this->handleMyLuckyTickets($user, $chatId, null, $page + $direction);
            } elseif ($context === 'detailed_referrals') {
                $page = (int) cache()->get("detailed_referrals_page_{$chatId}", 1);
                $this->handleDetailedReferralReport($user, $chatId, null, $page + $direction);
            } else {
                $page = (int) cache()->get("boost_page_{$chatId}", 0);
                $this->handleBoost($user, $chatId, $page + $direction);
            }
            return;
        }

        // Slash commands always override pending numeric/text/media input states.
        if (str_starts_with($text, '/')) {
            $this->clearUserState((string) $user->telegram_id);
            $this->handleGlobalCommand($user, $chatId, $text, $message);
            return;
        }

        if ($text === '/admin') {
            if ((string) $user->telegram_id === config('treasury.telegram_admin_id') && (string) $chatId === config('treasury.telegram_admin_id')) $this->showWithdrawalAdminMenu($chatId);
            return;
        }

        $adminChallenge = BotState::where('telegram_id', (string) $user->telegram_id)->where('state', 'awaiting_withdrawal_admin_password')->first();
        if ($adminChallenge && (string) $user->telegram_id === config('treasury.telegram_admin_id')) {
            $this->handleWithdrawalAdminPassword($user, $chatId, $message, $adminChallenge, $text);
            return;
        }

        if (in_array($this->normalizeRankingQuestion($text), ['what is the daily ranking', 'what is the daily referral ranking'], true)) {
            $this->clearUserState((string) $user->telegram_id);
            $this->sendDailyRankingExplanation($chatId);
            return;
        }

        $this->trackDailyInteraction($user, $chatId);

        // Admin /reply command
        if (str_starts_with($text, '/reply ')) {
            $this->handleAdminReplyCommand($user, $chatId, $text);
            return;
        }

        // /supportchat always escapes any active state and re-opens support chat
        if ($text === '/supportchat') {
            $this->clearUserState((string) $user->telegram_id);
            $this->handleContactUs($user, $chatId);
            return;
        }

        // State machine (withdrawal, wallet-setting, support, admin reply)
        $wState = BotState::where('telegram_id', (string) $user->telegram_id)
            ->whereIn('state', ['awaiting_reinvest_amount', 'awaiting_withdrawal_amount', 'awaiting_withdrawal_wallet', 'awaiting_set_wallet', 'awaiting_support_message', 'awaiting_send_red_packets_amount', 'awaiting_lucky_draw_tickets', 'awaiting_admin_support_reply', 'withdrawal_limit_gate'])
            ->latest()
            ->first();

        // Any recognised keyboard button escapes the current state
        $keyboardButtons = [
            '🍇 Deposit Grapes Finance', '🍷 Reinvest', '🥤 Withdrawal', '🍍 My Account',
            '🔄 Refer & Earn', '🍎 Daily Rewards', '🏝️ Deposit Promotion', '💻 Yield Calculator',
            '⚙️ Set Wallet', '❓ Contact Us', '✅ Status', '📔 History', '🤖 Affiliated Bots',
            '📅 Daily Referral Contest',
        ];

        // Media messages while in support state — intercept before text dispatch
        if ($wState && $wState->state === 'awaiting_support_message' && !in_array($text, $keyboardButtons)) {
            $mediaType = $this->detectMediaType($message);
            if ($mediaType) {
                $this->handleSupportMediaMessage($user, $chatId, $message, $mediaType);
                return;
            }
        }

        // Media messages while admin is in reply state — intercept before text dispatch
        if ($wState && $wState->state === 'awaiting_admin_support_reply' && !in_array($text, $keyboardButtons)) {
            $mediaType = $this->detectMediaType($message);
            if ($mediaType) {
                $this->handleAdminSupportMediaReply($user, $chatId, $message, $mediaType, $wState);
                return;
            }
        }

        if ($wState && !in_array($text, $keyboardButtons)) {
            match ($wState->state) {
                'awaiting_reinvest_amount'         => $this->isNumeric($text)
                    ? $this->handleReinvestAmountInput($user, $chatId, $text)
                    : $this->clearUserStateAndGoHome($user, $chatId),
                'awaiting_withdrawal_amount'       => $this->handleWithdrawalAmountInput($user, $chatId, $text, $wState),
                'awaiting_withdrawal_wallet'       => $this->handleWithdrawalWalletInput($user, $chatId, $text, $wState),
                'awaiting_set_wallet'              => $this->handleSetWalletInput($user, $chatId, $text),
                'awaiting_support_message'         => $this->handleSupportMessage($user, $chatId, $text),
                'awaiting_send_red_packets_amount' => $this->handleSendRedPacketsAmountInput($user, $chatId, $text),
                'awaiting_lucky_draw_tickets'       => $this->handleLuckyTicketQuantityInput($user, $chatId, $text),
                'awaiting_admin_support_reply'     => $this->handleAdminSupportReplyInput($user, $chatId, $text, $wState),
                'withdrawal_limit_gate'            => $this->clearUserStateAndGoHome($user, $chatId),
                default => null,
            };
            return;
        }

        if ($wState) {
            $this->clearUserState((string) $user->telegram_id);
        }

        match (true) {
            // Main menu
            $text === '🍇 Deposit Grapes Finance' => $this->handleDeposit($user, $chatId),
            $text === '🍷 Reinvest'               => $this->handleReinvest($user, $chatId),
            $text === '🥤 Withdrawal'              => $this->handleWithdrawal($user, $chatId),
            $text === '🍍 My Account'              => $this->handleMyAccount($user, $chatId),
            $text === '🔄 Refer & Earn'            => $this->handleReferEarn($user, $chatId),
            $text === '🍎 Daily Rewards'           => $this->handleDailyBonus($user, $chatId),
            // Deposit sub-menu
            $text === '🏝️ Deposit Promotion'      => $this->handleDepositPromotion($chatId),
            $text === '💻 Yield Calculator'        => $this->handleYieldCalculator($chatId),
            // Account sub-menu
            $text === '⚙️ Set Wallet'             => $this->handleSetWallet($user, $chatId),
            $text === '❓ Contact Us'              => $this->handleContactUs($user, $chatId),
            $text === '✅ Status'                  => $this->handleStatus($user, $chatId),
            $text === '📔 History'                 => $this->handleHistory($user, $chatId),
            $text === '🤖 Affiliated Bots'         => $this->handleAffiliatedBots($chatId),
            // Slash commands (inside gate)
            $text === '/dailyquests'               => $this->handleDailyQuests($user, $chatId),
            $text === '/deposit'                   => $this->handleDeposit($user, $chatId),
            $text === '/balance'                   => $this->handleMyAccount($user, $chatId),
            $text === '/reinvest'                  => $this->handleReinvest($user, $chatId),
            $text === '/validate'                  => $this->handleValidate($chatId),
            $text === '/supportchat'               => $this->handleContactUs($user, $chatId),
            $text === '/premium'                   => $this->handlePremium($user, $chatId),
            $text === '/piggybank'                 => $this->handlePiggyBank($user, $chatId),
            in_array($text, ['/luckydraw', '/lucky_draw'], true) => $this->handleLuckyDraw($user,$chatId),
            $text === '/mytickets'                 => $this->handleMyLuckyTickets($user,$chatId),
            $text === '/luckydraw_howtoplay'       => $this->handleLuckyDrawHowToPlay($chatId),
            $text === '/investment_history'        => $this->handleInvestmentHistory($user, $chatId),
            $text === '/withdrawal_history'        => $this->handleWithdrawalHistory($user, $chatId),
            $text === '/transaction_history'       => $this->handleTransactionHistory($user, $chatId),
            $text === '🧧 Red Packets'              => $this->handleGetRedPackets($user, $chatId),
            $text === 'Back 🍇'                    => $this->showMainMenu($chatId),
            $text === '/getredpackets'             => $this->handleGetRedPackets($user, $chatId),
            $text === '/sendredpackets'            => $this->handleSendRedPackets($user, $chatId),
            $text === '/promotion'                 => $this->handleDepositPromotion($chatId),
            $text === '/vault'                     => $this->handleVaultCommand($user,$chatId),
            $text === '/referral'                  => $this->handleReferEarn($user, $chatId),
            $text === '/invite'                    => $this->handleReferEarn($user, $chatId),
            $text === '📅 Daily Referral Contest'  => $this->handleDailyReferralRanking($chatId),
            // Numeric input is only valid while the yield calculator is active.
            // Unsolicited numbers or text at the main menu are ignored.
            $this->isNumeric($text) && cache()->get("yield_calc_{$chatId}")
                                               => $this->handleYieldCalculatorInput($chatId, (float) $text),
            default                                 => null,
        };
    }

    // ─── Callback handler ─────────────────────────────────────────────────

    public function handleCallbackQuery(array $callbackQuery): void
    {
        $callbackId = $callbackQuery['id'];
        $data       = $callbackQuery['data'] ?? '';
        $chatId     = (int) ($callbackQuery['message']['chat']['id'] ?? 0);
        $messageId  = (int) ($callbackQuery['message']['message_id'] ?? 0) ?: null;
        $fromTgId   = (string) ($callbackQuery['from']['id'] ?? '');

        // Admin withdrawal callbacks — handled before user lookup (admin may not be a registered user)
        if (str_starts_with($data, 'admin_process_withdrawal:')) {
            $this->handleAdminProcessWithdrawal($fromTgId, $chatId, $messageId, $callbackId, $data);
            return;
        }
        if (in_array($data, ['withdrawal_admin_summary', 'withdrawal_admin_process_all'], true)) {
            $this->handleWithdrawalAdminCallback($fromTgId, $chatId, $messageId, $callbackId, $data);
            return;
        }
        if (str_starts_with($data, 'admin_reject_withdrawal:')) {
            $this->handleAdminRejectWithdrawal($fromTgId, $chatId, $callbackId, $data);
            return;
        }

        $user = User::where('telegram_id', $fromTgId)->first();

        if (!$user) {
            $this->telegram->answerCallbackQuery($callbackId, 'Session expired. Please send /start.');
            return;
        }

        if ($user->isBanned()) {
            $this->telegram->answerCallbackQuery($callbackId, 'Your account is banned.');
            return;
        }

        match (true) {
            $data === 'verify_channel_join'          => $this->handleVerifyChannelJoin($user, $chatId, $messageId, $callbackId),
            $data === 'set_wallet_prompt'            => $this->handleSetWalletPromptCallback($user, $chatId, $messageId, $callbackId),
            $data === 'payout_balance'               => $this->handleBalance($user, $chatId),
            $data === 'payout_reinvest'              => $this->handleReinvest($user, $chatId),
            $data === 'cancel_reinvest'              => $this->handleCancelReinvest($callbackId, $chatId),
            str_starts_with($data, 'support_mark_read:') => $this->handleSupportMarkReadCallback(
                $user, $callbackId, (int) substr($data, strlen('support_mark_read:'))
            ),
            str_starts_with($data, 'support_view_history:') => $this->handleSupportViewHistoryCallback(
                $user, $chatId, $callbackId, (int) substr($data, strlen('support_view_history:'))
            ),
            str_starts_with($data, 'support_reply_user:') => $this->handleSupportReplyUserCallback(
                $user, $chatId, $callbackId,
                (int) substr($data, strlen('support_reply_user:')),
                $messageId
            ),
            $data === 'support_reply_admin' => $this->handleSupportReplyAdminCallback($user, $chatId, $callbackId),
            str_starts_with($data, 'confirm_reinvest:') => $this->investmentService->confirmReinvest(
                $user,
                substr($data, strlen('confirm_reinvest:')),
                $callbackId,
                $chatId
            ),
            $data === 'ref_tips'    => $this->handleTipsCallback($callbackId, $chatId),
            $data === 'dq_checkin' => $this->handleDailyQuestCheckin($user, $chatId, $callbackId),
            $data === 'dq_claim'   => $this->handleDailyQuestClaim($user, $chatId, $callbackId),
            str_starts_with($data, 'claim_rp:') => $this->handleClaimRedPacketCallback(
                $user, $chatId, $callbackId, (int) substr($data, strlen('claim_rp:'))
            ),
            str_starts_with($data, 'claim_art:') => $this->handleClaimAdminTaskCallback(
                $user, $chatId, $callbackId, (int) substr($data, strlen('claim_art:'))
            ),
            $data === 'rp_already_claimed' => $this->telegram->answerCallbackQuery($callbackId, '✅ You already claimed this red packet!', true),
            $data === 'view_daily_tasks' => $this->handleViewDailyTasksCallback($user, $chatId, $callbackId),
            $data === 'get_red_packets'  => $this->handleGetRedPacketsCallback($user, $chatId, $callbackId),
            $data === 'affiliated_bots'  => $this->handleAffiliatedBotsCallback($chatId, $callbackId),
            $data === 'ref_tutorial' => $this->handleReferralTutorialCallback($callbackId, $chatId),
            $data === 'ref_detailed_report' => $this->handleDetailedReferralReport($user, $chatId, $callbackId),
            $data === 'ref_daily_ranking' => $this->handleDailyReferralRankingCallback($chatId, $callbackId),
            $data === 'ref_daily_ranking_explained' => $this->handleDailyRankingExplanationCallback($chatId, $callbackId),
            $data === 'premium_member' => $this->handlePremium($user, $chatId),
            $data === 'premium_buy' => $this->handlePremiumCoinMenu($user, $chatId, $callbackId, $messageId),
            str_starts_with($data, 'premium_coin_') => $this->handlePremiumCoinCallback($user,$chatId,$callbackId,substr($data,strlen('premium_coin_')),$messageId),
            $data === 'piggy_bank' => $this->handlePiggyBank($user, $chatId, $callbackId),
            $data === 'piggy_buy' => $this->handlePiggyCoinMenu($user,$chatId,$callbackId),
            str_starts_with($data, 'piggy_coin_') => $this->handlePiggyCoinCallback($user,$chatId,$callbackId,substr($data,strlen('piggy_coin_')),$messageId),
            $data === 'vault_claim' => $this->handleVaultClaim($user,$chatId,$callbackId),
            $data === 'vault' => $this->handleVaultCommand($user,$chatId,$callbackId),
            $data === 'ref_lucky_draw' => $this->handleLuckyDraw($user,$chatId,$callbackId),
            str_starts_with($data, 'lucky_buy_') => $this->handleLuckyTicketPurchase($user,$chatId,$callbackId,(int)substr($data,strlen('lucky_buy_'))),
            str_starts_with($data, 'lucky_tickets_page:') => $this->handleMyLuckyTickets($user,$chatId,$callbackId,(int)substr($data,strlen('lucky_tickets_page:'))),
            $data === 'lucky_tickets_back' => $this->handleLuckyTicketsBack($chatId,$callbackId),
            $data === 'boost' => $this->handleBoost($user,$chatId,0),
            $data === 'hist_investment' => $this->handleInvestmentHistory($user,$chatId),
            $data === 'hist_withdrawal' => $this->handleWithdrawalHistory($user,$chatId),
            $data === 'hist_transaction' => $this->handleTransactionHistory($user,$chatId),
            $data === 'ref_red_packets' => $this->handleSendRedPackets($user,$chatId),
            $data === 'ref_stats' => $this->handleDetailedReferralReport($user,$chatId,$callbackId),
            str_starts_with($data, 'deposit_') => $this->handleDepositCoinCallback($user, $callbackId, $chatId, $data, $messageId),
            default => $this->telegram->answerCallbackQuery($callbackId),
        };
    }

    // ─── /start ───────────────────────────────────────────────────────────

    public function handleStart(User $user, int $chatId): void
    {
        if ($user->channel_joined) {
            // Stuck state: joined but bonus never credited
            if (!$user->welcome_bonus_claimed) {
                $bonusCredited = $this->userService->creditWelcomeBonusIfEligible($user);
                $user->refresh();
                if ($this->showMainMenu($chatId)) app(BotMigrationService::class)->sendRestoreNoticeIfEligible($user, $chatId, $this->telegram);
                if ($bonusCredited) {
                    $this->telegram->sendMessage(
                        $chatId,
                        "🍇 Welcome to Grapes Finance. You just received 1 TRX as your welcome bonus."
                    );
                }
                return;
            }
            $this->sendWelcomeBack($user, $chatId);
            return;
        }

        $isMember = $this->telegram->isUserMemberOfChannel($user->telegram_id);

        if (!$isMember) {
            $this->sendJoinPrompt($chatId);
            return;
        }

        $this->onChannelJoinConfirmed($user, $chatId);
    }

    // ─── Welcome back (returning users, /start only) ──────────────────────

    public function sendWelcomeBack(User $user, int $chatId): void
    {
        if ($this->showMainMenu($chatId)) app(BotMigrationService::class)->sendRestoreNoticeIfEligible($user, $chatId, $this->telegram);
    }

    // ─── Join prompt ──────────────────────────────────────────────────────

    public function sendJoinPrompt(int $chatId): void
    {
        $channel = config('telegram.required_channel', '@GrapesFinancePlatinumEdition');

        $text = "You need to join channel before continuing:\n{$channel}";

        // Plain message — no inline buttons. Bottom keyboard for verification.
        $keyboard = [
            'keyboard' => [
                [['text' => '✅ Joined']],
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => false,
            'selective'         => false,
        ];

        $this->telegram->sendMessage($chatId, $text, ['reply_markup' => $keyboard]);
    }

    // ─── "✅ Joined" bottom-keyboard handler ──────────────────────────────

    public function handleJoinedButton(User $user, int $chatId): void
    {
        // Already verified — just restore the main menu
        if ($user->channel_joined) {
            if ($this->showMainMenu($chatId)) app(BotMigrationService::class)->sendRestoreNoticeIfEligible($user, $chatId, $this->telegram);
            return;
        }

        // Try live membership check; fall back to trusting the tap if the bot
        // doesn't have channel-admin rights (getChatMember returns inaccessible)
        $isMember = $this->telegram->isUserMemberOfChannel($user->telegram_id);

        if (!$isMember) {
            // If the check returned false because the user genuinely hasn't joined,
            // we'd normally block. But if the API itself is failing (bot not admin),
            // blocking forever is worse — so we trust the tap and let them through.
            $checkAvailable = $this->telegram->isChatMemberCheckAvailable();

            if ($checkAvailable) {
                $this->telegram->sendMessage(
                    $chatId,
                    'Please join the channel first, then tap ✅ Joined.'
                );
                return;
            }
        }

        $this->onChannelJoinConfirmed($user, $chatId);
    }

    // ─── Verify channel join (legacy inline callback — kept for residual callbacks) ─────

    public function handleVerifyChannelJoin(User $user, int $chatId, ?int $messageId, string $callbackId): void
    {
        $isMember = $this->telegram->isUserMemberOfChannel($user->telegram_id);

        if (!$isMember) {
            $this->telegram->answerCallbackQuery($callbackId, '❌ You have not joined the channel yet!', false);
            if ($messageId) {
                $this->telegram->deleteMessage($chatId, $messageId);
            }
            $this->sendJoinPrompt($chatId);
            return;
        }

        $this->telegram->answerCallbackQuery($callbackId, '✅ Verified!', false);
        if ($messageId) {
            $this->telegram->deleteMessage($chatId, $messageId);
        }

        $this->onChannelJoinConfirmed($user, $chatId);
    }

    // ─── Channel join confirmed — shared handler ──────────────────────────

    private function onChannelJoinConfirmed(User $user, int $chatId): void
    {
        $user->update(['channel_joined' => true]);
        $user->refresh();

        // Finalize any pending referral and notify the referrer of the bonus
        $referrer = $this->referralService->finalizeReferral($user);
        if ($referrer) {
            $b1 = (float) $this->settings->get('referral_instant_bonus_level_1', '0.1');
            if ($b1 > 0) {
                $fmt = rtrim(rtrim(number_format($b1, 8), '0'), '.');
                $this->telegram->sendMessage(
                    (int) $referrer->telegram_id,
                    "+{$fmt} TRX earned as <u>Promotional Points</u> from <b>new referral</b>! Reinvest it to move the completed return into your withdrawable balance."
                );
            }
            $this->quests()->track($referrer, 'invite_5_referrals', 1, 'referral_' . $user->id);
        }

        $appliedBoost = app(InvestmentBoostService::class)->applyPendingFor($user);
        if ($appliedBoost) {
            $remaining = $this->formatBoostRemaining((int) $appliedBoost['after']);
            $this->telegram->sendMessage(
                (int) $appliedBoost['referrer']->telegram_id,
                "🚀 <b>Investment Boosted!</b>\nA new referral joined through your Boost Link.\n<b>Investment ID:</b> #{$appliedBoost['investment']->id}\n<b>New time remaining:</b> {$remaining}"
            );
        }

        $bonusCredited = $this->userService->creditWelcomeBonusIfEligible($user);
        $user->refresh();
        $this->sendWelcomeSequence($user, $chatId, $bonusCredited);
    }

    // ─── Welcome sequence (3 messages + menu) ────────────────────────────

    public function sendWelcomeSequence(User $user, int $chatId, bool $bonusCredited = false): void
    {
        $referralLink = $this->referralService->getReferralLink($user);

        // ── Message 1: Admin message (with dynamic referral link) ─────────
        $adminMsg = $this->settings->get('admin_message', $this->defaultAdminMessage());
        $adminMsg = str_replace('{referral_link}', $referralLink, $adminMsg);
        $this->telegram->sendMessage($chatId, $adminMsg);

        // ── Message 2: Featured content ───────────────────────────────────
        $featuredContent = $this->settings->get('featured_content', $this->defaultFeaturedContent());
        $this->telegram->sendMessage($chatId, $featuredContent);

        // ── Message 3: Image + caption + main keyboard ────────────────────
        if ($this->showMainMenu($chatId)) app(BotMigrationService::class)->sendRestoreNoticeIfEligible($user, $chatId, $this->telegram);

        // ── Message 4: Welcome bonus notification (last, only when credited) ─
        if ($bonusCredited) {
            $this->telegram->sendMessage(
                $chatId,
                "🍇 Welcome to Grapes Finance. You just received 1 TRX as your welcome bonus."
            );
        }
    }

    // ─── Main bottom keyboard menu ────────────────────────────────────────

    public function showMainMenu(int $chatId, bool $includeWelcomeImage = true): bool
    {
        $imageUrl    = $this->settings->get('welcome_image_url', 'https://i.ibb.co/21LWgchM/photo-2025-04-23-13-43-54.jpg');
        $captionText = $this->settings->get('welcome_message', $this->defaultWelcomeMessage());

        $keyboard = [
            'keyboard' => [
                [['text' => '🍇 Deposit Grapes Finance']],
                [['text' => '🍷 Reinvest'], ['text' => '🥤 Withdrawal'], ['text' => '🍍 My Account']],
                [['text' => '🔄 Refer & Earn'], ['text' => '🍎 Daily Rewards']],
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => false,
            'selective'         => false,
        ];

        if ($includeWelcomeImage && !empty($imageUrl)) {
            $response = $this->telegram->sendPhoto($chatId, $imageUrl, $captionText, ['reply_markup' => $keyboard]);

            // Never leave the user without the menu if Telegram's photo endpoint
            // is temporarily unavailable.
            if (!($response['ok'] ?? false)) {
                $fallback = $this->telegram->sendMessage($chatId, $captionText, ['reply_markup' => $keyboard]);
                return (bool) ($fallback['ok'] ?? false);
            }
            return true;
        } else {
            $response = $this->telegram->sendMessage($chatId, $captionText, ['reply_markup' => $keyboard]);
            return (bool) ($response['ok'] ?? false);
        }
    }

    // ─── Menu actions ─────────────────────────────────────────────────────

    private function handlePremium(User $user, int $chatId): void
    {
        $status = $user->isPremium() ? '⭐ Premium Member' : 'Normal Member';
        $text =
            "<b>Your Membership Status:</b>\n" .
            "<blockquote><b>{$status}</b></blockquote>\n\n" .
            "<u>Premium Membership Benefits</u>\n" .
            "As a <b>Premium Member</b>, you will enjoy:\n" .
            "- 🎖 <b>Special Badge</b> in our notification channel.\n" .
            "- 🛡 <b>Premium Support</b> with a dedicated team responding to tickets within 1 hour.\n" .
            "- 💰 <b>50% Extra Bonus</b> earned from referral deposits.\n" .
            "- 🎁 <b>10% Extra Deposit Bonus</b> on all future deposits.\n" .
            "- 🚀 <b>Guaranteed Immediate Payouts</b> on all withdrawals.\n" .
            "- 🔓 <b>No Withdrawal Limit</b> – All restrictions removed permanently.\n" .
            "- 👥 <b>Multiple Accounts</b> are allowed, up to 3 accounts per user.";
        if (!$user->isPremium()) $text .= "\n\n<blockquote>To join Premium Membership, please complete your payment using the link below:\n<b>Pay Now</b></blockquote>\n\n<b>Upgrade today for just \$88.98 and unlock these exclusive lifetime privileges!</b>";
        else $text .= "\n\n✅ <b>Your lifetime Premium Membership is active.</b>";
        $keyboard = $user->isPremium() ? null : ['inline_keyboard'=>[[['text'=>'➡️ Pay $88.98 Lifetime Membership','callback_data'=>'premium_buy']]]];
        $image=(string)config('premium.image_path');
        if($image!==''&&is_file($image)){$response=$this->telegram->sendPhoto($chatId,$image);if(!($response['ok']??false))Log::warning('Premium image could not be delivered.');}
        $this->telegram->sendMessage($chatId,$text,$keyboard?['reply_markup'=>$keyboard]:[]);
    }

    private function handlePremiumCoinMenu(User $user,int $chatId,string $callbackId,?int $messageId):void
    {
        if($user->isPremium()){$this->telegram->answerCallbackQuery($callbackId,'Your Premium Membership is already active.',true);return;}
        $rows=[[['text'=>'TRX','callback_data'=>'premium_coin_trx']]];$others=array_values(array_filter(OxaPayService::DEPOSIT_COINS,fn($c)=>$c!=='TRX'));foreach(array_chunk($others,4)as$chunk)$rows[]=array_map(fn($coin)=>['text'=>$coin,'callback_data'=>'premium_coin_'.strtolower($coin)],$chunk);
        $this->telegram->answerCallbackQuery($callbackId);$this->telegram->sendMessage($chatId,"<b>Select your preferred payment coin and network below.</b>\n\nYour payment request will be created for the <b>\$88.98 lifetime Premium Membership</b>.",['reply_markup'=>['inline_keyboard'=>$rows]]);
    }

    private function handlePremiumCoinCallback(User $user,int $chatId,string $callbackId,string $coin,?int $messageId):void
    {
        $coin=strtoupper($coin);if($user->isPremium()){$this->telegram->answerCallbackQuery($callbackId,'Premium is already active.',true);return;}if(!in_array($coin,OxaPayService::DEPOSIT_COINS,true)||!$this->oxaPay->isCoinSupported($coin)){$this->telegram->answerCallbackQuery($callbackId,'This coin is currently unavailable.',true);return;}
        $this->telegram->answerCallbackQuery($callbackId,'Generating secure payment address…');
        if($messageId)$this->telegram->deleteMessage($chatId,$messageId);
        $processing=$this->telegram->sendMessage($chatId,'Generating secure payment address...');$processingId=$processing['result']['message_id']??null;
        if($coin==='USDT'){$this->handlePremiumUsdtNetworkPayments($user,$chatId,$processingId);return;}
        usleep(500000);if($processingId)$this->telegram->deleteMessage($chatId,$processingId);
        $payment=PremiumPayment::create(['user_id'=>$user->id,'telegram_id'=>(string)$user->telegram_id,'price_usd'=>config('premium.price_usd'),'pay_currency'=>$coin,'network'=>$this->oxaPay->getNetworkForCurrency($coin),'reference'=>'premium_'.$user->telegram_id.'_'.Str::lower(Str::random(12)),'status'=>'pending','expires_at'=>now()->addMinutes(config('premium.payment_lifetime_minutes')),'metadata'=>['payment_purpose'=>'premium_membership']]);
        try{$result=$this->oxaPay->createPremiumWhiteLabelPayment($payment);$payment->update(['oxapay_track_id'=>$result['track_id'],'payment_address'=>$result['address'],'memo'=>$result['memo'],'pay_amount'=>$result['pay_amount'],'network'=>$result['network'],'metadata'=>['payment_purpose'=>'premium_membership','qr_code'=>$result['qr_code'],'oxapay_response'=>$result['raw']]]);if($processingId)$this->telegram->deleteMessage($chatId,$processingId);$amount=$result['pay_amount']!==null?rtrim(rtrim(number_format((float)$result['pay_amount'],8,'.',''),'0'),'.'):'the exact amount shown by your wallet';$memo=$result['memo']?"\nMemo/Tag: <code>{$result['memo']}</code>":'';$text="<blockquote>Premium Membership Payment Instructions</blockquote>\n\nTo activate your lifetime Premium Membership, please <i>transfer the exact payment amount</i> using the currency and network shown below.\n\n<b>Important Notice:</b> <i>We are not liable for payments made in incorrect currencies or on an incorrect network.</i>\n\n<b>Membership Price:</b>\n\$88.98 USD\n\n<b>Exact Payment Amount:</b>\n{$amount} {$coin}\n\n<b>Payment Network:</b>\n{$result['network']}\n\n<b>Payment Confirmation:</b>\nYour Premium Membership will be <i>automatically activated</i> after OxaPay confirms the payment.\n\n<b>Need Assistance?</b>\nIf you encounter any issues, contact our support team by sending a message to /supportchat.\n\nThis payment address expires in <b><u>30 minutes</u></b>. Please send exactly <b><u>{$amount} {$coin}</u></b>.";$this->telegram->sendMessage($chatId,$text);$this->telegram->sendMessage($chatId,"Premium Membership Payment Address ({$coin} - {$result['network']}):\n<code>{$result['address']}</code>{$memo}");}catch(\Throwable $e){if($processingId)$this->telegram->deleteMessage($chatId,$processingId);$payment->update(['status'=>'failed','metadata'=>['payment_purpose'=>'premium_membership','safe_error'=>'Payment address generation failed.']]);Log::error('Premium payment generation failed',['payment_id'=>$payment->id,'error'=>$e->getMessage()]);$this->telegram->sendMessage($chatId,'Unable to generate the Premium Membership payment address right now. Please try again shortly.');}
    }

    private function handlePremiumUsdtNetworkPayments(User $user,int $chatId,?int $processingId=null):void
    {
        $addresses=[];$amounts=[];$requestGroup='premium_usdt_'.$user->telegram_id.'_'.Str::lower(Str::random(12));
        foreach($this->oxaPay->getUsdtDepositNetworks() as $label=>$network){$payment=PremiumPayment::create(['user_id'=>$user->id,'telegram_id'=>(string)$user->telegram_id,'price_usd'=>config('premium.price_usd'),'pay_currency'=>'USDT','network'=>$network,'reference'=>$requestGroup.'_'.strtolower($label),'status'=>'pending','expires_at'=>now()->addMinutes(30)]);try{$result=$this->oxaPay->createPremiumWhiteLabelPayment($payment,$network);$payment->update(['oxapay_track_id'=>$result['track_id'],'payment_address'=>$result['address'],'memo'=>$result['memo'],'pay_amount'=>$result['pay_amount'],'network'=>$result['network'],'metadata'=>['payment_purpose'=>'premium_membership','request_group'=>$requestGroup,'network_label'=>$label,'qr_code'=>$result['qr_code'],'oxapay_response'=>$result['raw']]]);$addresses[$label]=['network'=>$result['network'],'address'=>$result['address'],'memo'=>$result['memo']];$amounts[$label]=$result['pay_amount'];}catch(\Throwable $e){$payment->update(['status'=>'failed','metadata'=>['payment_purpose'=>'premium_membership','request_group'=>$requestGroup,'network_label'=>$label,'safe_error'=>'Payment address generation failed.']]);Log::error('Premium USDT network payment generation failed',['payment_id'=>$payment->id,'network'=>$network,'error'=>$e->getMessage()]);}}
        if($processingId)$this->telegram->deleteMessage($chatId,$processingId);
        if(!$addresses){$this->telegram->sendMessage($chatId,'Unable to generate the Premium Membership payment addresses right now. Please try again shortly.');return;}
        $amount=rtrim(rtrim(number_format((float)reset($amounts),8,'.',''),'0'),'.');$text="<blockquote>Premium Membership Payment Instructions</blockquote>\n\nTo activate your lifetime Premium Membership, please <i>transfer the exact payment amount</i> using <b>one</b> of the USDT networks shown below.\n\n<b>Important Notice:</b> <i>Use only the network that matches the selected address. We are not liable for payments made on an incorrect network.</i>\n\n<b>Membership Price:</b>\n\$88.98 USD\n\n<b>Exact Payment Amount:</b>\n{$amount} USDT\n\n<b>Payment Confirmation:</b>\nYour Premium Membership will be <i>automatically activated</i> after OxaPay confirms the payment.\n\n<b>Need Assistance?</b>\nContact our support team by sending a message to /supportchat.\n\nThese payment addresses expire in <b><u>30 minutes</u></b>. Send payment to only one address.";$this->telegram->sendMessage($chatId,$text);$wallet="Premium Membership Payment Addresses (USDT):\n";foreach($addresses as $label=>$item){$wallet.="\n<b>{$label}:</b>\n<code>{$item['address']}</code>";if($item['memo'])$wallet.="\nMemo/Tag: <code>{$item['memo']}</code>";$wallet.="\n";}$this->telegram->sendMessage($chatId,trim($wallet));
    }

    private function handlePiggyBank(User $user, int $chatId, ?string $callbackId = null): void
    {
        if ($callbackId) $this->telegram->answerCallbackQuery($callbackId);
        $service=app(PiggyBankService::class); $bank=$service->current($user);
        $amount=(float)$bank->accumulated_trx; $maximum=(float)config('piggy_bank.maximum_trx');
        $percent=$maximum>0?min(100,(int)floor(($amount/$maximum)*100)):0; $filled=(int)floor($percent/5);
        $bar=str_repeat('▓',$filled).str_repeat('░',20-$filled);
        $amountText=rtrim(rtrim(number_format($amount,8,'.',''),'0'),'.'); if($amountText==='')$amountText='0';
        $remaining=now('UTC')->diff($service->cycleStart()->addWeek());
        $countdown=strtoupper("{$remaining->d} DAYS, {$remaining->h} HOURS, {$remaining->i} MINUTES");
        $text="🐖 <b>Piggy Bank</b>\n<code>{$bar}</code> {$percent}%\nAccumulated: {$amountText} / 5000 TRX\n\nThe Piggy Bank is a special bonus that accumulates as you deposit and reinvest.\nFor every 1 TRX you deposit or reinvest, you will get 5 times the amount added to your Piggy Bank!\n\n<blockquote><u>How it works?</u>\n<b>Step 1:</b> Gain 5 TRX for every 1 TRX deposited or reinvested.\n<b>Step 2:</b> The maximum limit is 5000 TRX in your Piggy Bank.\n<b>Step 3:</b> Claim the bonus in your Piggy Bank before the weekly reset!</blockquote>\n\n‼️ <b>TIME REMAINING UNTIL RESET</b> ‼️\n<code>{$countdown}</code>\n\nYou can claim your Piggy Bank bonus anytime before the weekly reset. To claim, simply purchase the Piggy Bank for \$68.98, and your bonus will be added to your balance.\n\n<u>How to claim your Piggy Bank bonus?</u>\n<b>Step 1:</b> Click the button below to complete your purchase.\n<b>Step 2:</b> Your bonus will be automatically transferred to your balance upon successful payment.";
        $extra=['reply_markup'=>['inline_keyboard'=>[[['text'=>'🐖 Claim Piggy Bank for $68.98','callback_data'=>'piggy_buy']]]]];
        $this->telegram->sendMessage($chatId,$text,$extra);
    }

    private function handlePiggyCoinMenu(User $user,int $chatId,string $callbackId):void
    {
        $bank=app(PiggyBankService::class)->current($user);
        $rows=[[['text'=>'TRX','callback_data'=>'piggy_coin_trx']]]; $others=array_values(array_filter(OxaPayService::DEPOSIT_COINS,fn($c)=>$c!=='TRX')); foreach(array_chunk($others,4)as$chunk)$rows[]=array_map(fn($coin)=>['text'=>$coin,'callback_data'=>'piggy_coin_'.strtolower($coin)],$chunk);
        $this->telegram->answerCallbackQuery($callbackId); $this->telegram->sendMessage($chatId,"<b>Select your preferred payment coin and network below.</b>\n\nYour payment request will be created for the <b>\$68.98 Piggy Bank claim</b>.",['reply_markup'=>['inline_keyboard'=>$rows]]);
    }

    private function handlePiggyCoinCallback(User $user,int $chatId,string $callbackId,string $coin,?int $messageId=null):void
    {
        $coin=strtoupper($coin); $bank=app(PiggyBankService::class)->current($user);
        if(!in_array($coin,OxaPayService::DEPOSIT_COINS,true)||!$this->oxaPay->isCoinSupported($coin)){$this->telegram->answerCallbackQuery($callbackId,'This coin is currently unavailable.',true);return;}
        $this->telegram->answerCallbackQuery($callbackId,'Generating secure payment address…');
        if($messageId)$this->telegram->deleteMessage($chatId,$messageId);
        $processing=$this->telegram->sendMessage($chatId,'Generating secure payment address...');$processingId=$processing['result']['message_id']??null;
        if($coin==='USDT'){$this->handlePiggyUsdtNetworkPayments($user,$chatId,$bank,$processingId);return;}
        usleep(500000);if($processingId)$this->telegram->deleteMessage($chatId,$processingId);
        $payment=PiggyBankPayment::create(['user_id'=>$user->id,'piggy_bank_id'=>$bank->id,'telegram_id'=>(string)$user->telegram_id,'cycle_started_at'=>$bank->cycle_started_at,'bonus_trx'=>$bank->accumulated_trx,'price_usd'=>config('piggy_bank.price_usd'),'pay_currency'=>$coin,'network'=>$this->oxaPay->getNetworkForCurrency($coin),'reference'=>'piggy_'.$user->telegram_id.'_'.Str::lower(Str::random(12)),'status'=>'pending','expires_at'=>now()->addMinutes(config('piggy_bank.payment_lifetime_minutes')),'metadata'=>['payment_purpose'=>'piggy_bank_claim','piggy_bank_id'=>$bank->id]]);
        try{$result=$this->oxaPay->createPiggyBankWhiteLabelPayment($payment);$payment->update(['oxapay_track_id'=>$result['track_id'],'payment_address'=>$result['address'],'memo'=>$result['memo'],'pay_amount'=>$result['pay_amount'],'network'=>$result['network'],'metadata'=>['qr_code'=>$result['qr_code'],'oxapay_response'=>$result['raw']]]);$amount=$result['pay_amount']!==null?rtrim(rtrim(number_format((float)$result['pay_amount'],8,'.',''),'0'),'.'):'the exact amount shown by your wallet';$memo=$result['memo']?"\nMemo/Tag: <code>{$result['memo']}</code>":'';$text="<blockquote>Piggy Bank Payment Instructions</blockquote>\n\nTo claim your Piggy Bank bonus, please <i>transfer the exact payment amount</i> using the currency and network shown below.\n\n<b>Important Notice:</b> <i>We are not liable for payments made in incorrect currencies or on an incorrect network.</i>\n\n<b>Piggy Bank Price:</b>\n\$68.98 USD\n\n<b>Exact Payment Amount:</b>\n{$amount} {$coin}\n\n<b>Payment Network:</b>\n{$result['network']}\n\n<b>Payment Confirmation:</b>\nYour Piggy Bank bonus will be <i>automatically credited</i> after OxaPay confirms the payment.\n\n<b>Need Assistance?</b>\nIf you encounter any issues, contact our support team by sending a message to /supportchat.\n\nThis payment address expires in <b><u>30 minutes</u></b>. Please send exactly <b><u>{$amount} {$coin}</u></b>.";$this->telegram->sendMessage($chatId,$text);$this->telegram->sendMessage($chatId,"Piggy Bank Payment Address ({$coin} - {$result['network']}):\n<code>{$result['address']}</code>{$memo}");}catch(\Throwable $e){$payment->update(['status'=>'failed','metadata'=>['safe_error'=>'Payment address generation failed.']]);Log::error('Piggy Bank payment generation failed',['payment_id'=>$payment->id,'error'=>$e->getMessage()]);$this->telegram->sendMessage($chatId,'Unable to generate the Piggy Bank payment address right now. Please try again shortly.');}
    }

    private function handlePiggyUsdtNetworkPayments(User $user,int $chatId,\App\Models\PiggyBank $bank,?int $processingId=null):void
    {
        $addresses=[];$amounts=[];$requestGroup='piggy_usdt_'.$user->telegram_id.'_'.Str::lower(Str::random(12));
        foreach($this->oxaPay->getUsdtDepositNetworks() as $label=>$network){$payment=PiggyBankPayment::create(['user_id'=>$user->id,'piggy_bank_id'=>$bank->id,'telegram_id'=>(string)$user->telegram_id,'cycle_started_at'=>$bank->cycle_started_at,'bonus_trx'=>$bank->accumulated_trx,'price_usd'=>config('piggy_bank.price_usd'),'pay_currency'=>'USDT','network'=>$network,'reference'=>$requestGroup.'_'.strtolower($label),'status'=>'pending','expires_at'=>now()->addMinutes(30)]);try{$result=$this->oxaPay->createPiggyBankWhiteLabelPayment($payment,$network);$payment->update(['oxapay_track_id'=>$result['track_id'],'payment_address'=>$result['address'],'memo'=>$result['memo'],'pay_amount'=>$result['pay_amount'],'network'=>$result['network'],'metadata'=>['payment_purpose'=>'piggy_bank_claim','piggy_bank_id'=>$bank->id,'request_group'=>$requestGroup,'network_label'=>$label,'qr_code'=>$result['qr_code'],'oxapay_response'=>$result['raw']]]);$addresses[$label]=['network'=>$result['network'],'address'=>$result['address'],'memo'=>$result['memo']];$amounts[$label]=$result['pay_amount'];}catch(\Throwable $e){$payment->update(['status'=>'failed','metadata'=>['payment_purpose'=>'piggy_bank_claim','piggy_bank_id'=>$bank->id,'request_group'=>$requestGroup,'network_label'=>$label,'safe_error'=>'Payment address generation failed.']]);Log::error('Piggy Bank USDT network payment generation failed',['payment_id'=>$payment->id,'network'=>$network,'error'=>$e->getMessage()]);}}
        if($processingId)$this->telegram->deleteMessage($chatId,$processingId);
        if(!$addresses){$this->telegram->sendMessage($chatId,'Unable to generate the Piggy Bank payment addresses right now. Please try again shortly.');return;}
        $amount=rtrim(rtrim(number_format((float)reset($amounts),8,'.',''),'0'),'.');$text="<blockquote>Piggy Bank Payment Instructions</blockquote>\n\nTo claim your Piggy Bank bonus, please <i>transfer the exact payment amount</i> using <b>one</b> of the USDT networks shown below.\n\n<b>Important Notice:</b> <i>Use only the network that matches the selected address. We are not liable for payments made on an incorrect network.</i>\n\n<b>Piggy Bank Price:</b>\n\$68.98 USD\n\n<b>Exact Payment Amount:</b>\n{$amount} USDT\n\n<b>Payment Confirmation:</b>\nYour Piggy Bank bonus will be <i>automatically credited</i> after OxaPay confirms the payment.\n\n<b>Need Assistance?</b>\nContact our support team by sending a message to /supportchat.\n\nThese payment addresses expire in <b><u>30 minutes</u></b>. Send payment to only one address.";$this->telegram->sendMessage($chatId,$text);$wallet="Piggy Bank Payment Addresses (USDT):\n";foreach($addresses as $label=>$item){$wallet.="\n<b>{$label}:</b>\n<code>{$item['address']}</code>";if($item['memo'])$wallet.="\nMemo/Tag: <code>{$item['memo']}</code>";$wallet.="\n";}$this->telegram->sendMessage($chatId,trim($wallet));
    }

    private function handleLuckyDraw(User $user,int $chatId,?string $callbackId=null):void
    {
        if($callbackId)$this->telegram->answerCallbackQuery($callbackId);
        $service=app(LuckyDrawService::class);$draw=$service->current();$count=\App\Models\LuckyDrawTicket::where('lucky_draw_id',$draw->id)->count();$minimum=(int)$draw->minimum_tickets;$progress=min(100,(int)floor(($count/max(1,$minimum))*100));$filled=(int)floor($progress/5);$bar=str_repeat('▓',$filled).str_repeat('░',20-$filled);$shortfall=max(0,$minimum-$count);$tz=config('lucky_draw.timezone');$start=$draw->starts_at->copy()->setTimezone($tz)->format('d/m/Y H:i');$end=$draw->ends_at->copy()->setTimezone($tz)->format('d/m/Y H:i');
        $last=\App\Models\LuckyDraw::where('status','completed')->orderByDesc('draw_number')->with('winners.ticket')->first();$lastText="Last Draw Details:\nDraw Number: None\nLast Draw Date &amp; Time: None\n\nLast Draw Winners:\nNo completed draw yet.";if($last){$lastTime=$last->settled_at?->copy()->setTimezone($tz)->format('d/m/Y H:i')??'None';$lines=[];foreach($last->winners->take(3) as $winner){$ordinal=match($winner->position){1=>'1st',2=>'2nd',3=>'3rd',default=>$winner->position.'th'};$prize=number_format((float)$winner->prize_trx,2);$lines[]="{$ordinal}: Ticket {$winner->ticket->ticket_number} - {$prize} TRX";}$lastText="Last Draw Details:\n<b>Draw Number:</b> {$last->draw_number}\n<b>Last Draw Date &amp; Time:</b> {$lastTime}\n\nLast Draw Winners:\n".($lines?implode("\n",$lines):'No winners.');}
        $details="🎉 <b>Lucky Draw Details</b> 🎉\n\n<b>Draw Number:</b> Draw No. {$draw->draw_number}\n<b>Start Time:</b> {$start} (UTC+8)\n<b>End Time:</b> {$end} (UTC+8)\n<b>Progress:</b> <code>{$bar}</code> {$progress}%\n<b>Shortfall:</b> {$shortfall} more tickets needed to start\n<b>Rollover:</b> Yes\n\n{$lastText}\n\n📥 <b>Check Your Tickets:</b> Send /mytickets to view all tickets you have purchased for the next draw.\n\n❓ <b>How to play:</b> Send /luckydraw_howtoplay on what is Lucky Draw about.";
        $this->telegram->sendMessage($chatId,$details);
        $wallet=$user->wallet_address?'<code>'.htmlspecialchars($user->wallet_address,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</code>':'Not Set';$credits=(int)$user->fresh()->lucky_draw_credits;$maximum=(int)config('lucky_draw.max_tickets_per_user',10);$owned=\App\Models\LuckyDrawTicket::where('lucky_draw_id',$draw->id)->where('user_id',$user->id)->count();$available=max(0,min($credits,$maximum-$owned));
        $instruction=$available>0?"<b>How many tickets do you want to purchase?</b>\nTap a quantity below or type any whole number from 1 to {$available}.\nMaximum per draw: {$maximum} tickets.":"<b>You have reached the maximum of {$maximum} tickets for this draw.</b>";
        $purchase="<blockquote><u><b>Prizes:</b></u>\n🥇 1st - 1 TRX\n🥈 2nd - 0.5 TRX\n🥉 3rd - 0.25 TRX\n🏅 4th - 20th - 0.1 TRX each\n⭐ 21st - 50th - 0.05 TRX each\n🏆 51st - 100th - 0.025 TRX each</blockquote>\nAll winners will have the prizes paid directly to their withdrawable Grapes Finance balance after draw time.\n\n<b>Your Wallet Address:</b> {$wallet}\n\n<b>Your Available Credits:</b> 💎 {$credits}\n<b>Your Tickets in This Draw:</b> {$owned}/{$maximum}\n1 Credit = 1 Draw Ticket\n\n<i>*1 New Referral = 1 Credit</i>\n\n{$instruction}";
        if($available>0)BotState::updateOrCreate(['telegram_id'=>(string)$user->telegram_id],['user_id'=>$user->id,'state'=>'awaiting_lucky_draw_tickets','data'=>null,'expires_at'=>now()->addHours(2)]);else $this->clearUserState((string)$user->telegram_id);
        $keyboard=['keyboard'=>$available>0?[[['text'=>'1'],['text'=>'5'],['text'=>'2']],[['text'=>'Back 🍇']]]:[[['text'=>'Back 🍇']]],'resize_keyboard'=>true,'one_time_keyboard'=>false,'selective'=>false];
        $this->telegram->sendMessage($chatId,$purchase,['reply_markup'=>$keyboard]);
    }

    private function handleLuckyTicketPurchase(User $user,int $chatId,string $callbackId,int $quantity):void
    {
        if(!in_array($quantity,[1,2,5,10],true)){$this->telegram->answerCallbackQuery($callbackId,'Invalid ticket quantity.',true);return;}
        try{$result=app(LuckyDrawService::class)->purchase($user,$quantity);$this->telegram->answerCallbackQuery($callbackId,'Tickets purchased successfully!',true);$this->sendLuckyTicketPurchaseConfirmation($chatId,$result,$quantity);}catch(\Throwable $e){$this->telegram->answerCallbackQuery($callbackId,$e->getMessage(),true);}
    }

    private function handleLuckyTicketQuantityInput(User $user,int $chatId,string $text):void
    {
        if(!preg_match('/^\d+$/',trim($text))||(int)$text<1){$this->telegram->sendMessage($chatId,'Please select or enter a whole number of tickets. Minimum: 1 ticket.');return;}
        $quantity=(int)$text;
        try{$result=app(LuckyDrawService::class)->purchase($user,$quantity);$this->clearUserState((string)$user->telegram_id);$this->sendLuckyTicketPurchaseConfirmation($chatId,$result,$quantity,true);}catch(\Throwable $e){$this->telegram->sendMessage($chatId,$e->getMessage());}
    }

    private function sendLuckyTicketPurchaseConfirmation(int $chatId,array $result,int $quantity,bool $showBackButton=false):void
    {
        $extra=$showBackButton?['reply_markup'=>['keyboard'=>[[['text'=>'Back 🍇']]],'resize_keyboard'=>true]]:[];
        $this->telegram->sendMessage($chatId,"✅ <b>Lucky Draw Tickets Purchased</b>\n\n<b>Draw Number:</b> {$result['draw']->draw_number}\n<b>Tickets Purchased:</b> {$quantity}\n<b>Remaining Credits:</b> {$result['credits']}\n\nSend /mytickets to view your ticket numbers.",$extra);
    }

    private function handleMyLuckyTickets(User $user,int $chatId,?string $callbackId=null,int $page=1):void
    {
        if($callbackId)$this->telegram->answerCallbackQuery($callbackId);
        $draw=app(LuckyDrawService::class)->current();$query=\App\Models\LuckyDrawTicket::where('lucky_draw_id',$draw->id)->where('user_id',$user->id)->orderBy('id');$total=$query->count();$lastPage=max(1,(int)ceil($total/20));$page=max(1,min($page,$lastPage));$tickets=$query->forPage($page,20)->pluck('ticket_number');
        cache()->put("pagination_context_{$chatId}",'lucky_tickets',now()->addMinutes(30));cache()->put("lucky_tickets_page_{$chatId}",$page,now()->addMinutes(30));
        $text="<b>Your Tickets for the Next Draw (Draw No: {$draw->draw_number})</b>\n\n<b>Total Tickets:</b> {$total}\n<b>Page:</b> {$page}/{$lastPage}";if($tickets->isEmpty())$text.="\n\nYou have not purchased any tickets for the next draw yet.";else $text.="\n\n".$tickets->map(fn($number)=>"🎟 <code>{$number}</code>")->implode("\n");
        $navigation=[];if($page>1)$navigation[]=['text'=>'⬅️ Previous'];if($page<$lastPage)$navigation[]=['text'=>'Next ➡️'];$keyboard=[];if($navigation)$keyboard[]=$navigation;$keyboard[]=[['text'=>'Back 🍇']];
        $this->telegram->sendMessage($chatId,$text,['reply_markup'=>['keyboard'=>$keyboard,'resize_keyboard'=>true,'one_time_keyboard'=>false,'selective'=>false]]);
    }

    private function handleLuckyTicketsBack(int $chatId,string $callbackId):void
    {
        $this->telegram->answerCallbackQuery($callbackId);$this->showMainMenu($chatId);
    }

    private function handleLuckyDrawHowToPlay(int $chatId):void
    {
        $how="🎲 <u><b>How to Play the Lucky Draw</b></u> 🎲\n\n💡 <b>Step 1:</b> <i>Purchase Tickets</i>\n🔶 Each ticket costs 1 credit.\n🔶 You can purchase multiple tickets to increase your chances of winning.\n\n💡 <b>Step 2:</b> <i>Wait for the Draw</i>\n🔶 Draws are held daily at a specified time.\n🔶 The winning tickets are selected randomly.\n\n💡 <b>Step 3:</b> <i>Check Results</i>\n🔶 If your ticket wins, the prize will be added to your withdrawable Grapes Finance balance automatically.\n🔶 You will also receive a notification with the prize details.\n\n💡 <b>Step 4:</b> <i>Keep Playing!</i>\n🔶 Didn’t win this time? No worries! Join the next draw and try again.\n\n📢 <b>Rules:</b>\n🔷 Make sure your wallet is set before purchasing tickets.\n🔷 Tickets are non-refundable.\n🔷 If minimum tickets are not issued, the draw will be rolled over.\n\n🎉 <b>Good Luck!</b>\n💬 <i>For support, contact us via /supportchat.</i>";
        $earn="💰 <u><b>How to Earn Credits</b></u> 💰\n\n👥 <b>Earn Credits via Referrals</b>\n🔶 Invite your friends to join the platform using your referral link.\n🔶 For each referral, you earn 1 credit.\n🔶 More referrals mean more credits, and more credits mean more tickets!\n\n🌟 <b>Referral Benefits:</b>\n🔷 Earn credits for every friend who signs up directly under you.\n🔷 Use these credits to join the Lucky Draw and win exciting prizes.\n\n🚀 <b>Start Referring Now!</b>\n💬 <i>Need help with referrals? Contact us via /supportchat.</i>";
        $this->telegram->sendMessage($chatId,$how);$this->telegram->sendMessage($chatId,$earn);
    }

    private function handleDeposit(User $user, int $chatId): void
    {
        $msg1 =
            "<b>LIQUIDITY FARMING</b>\n" .
            "Maximise capital efficiency with permissionless loans, leveraged positions &amp; automated strategies.\n\n" .
            "🍷 <u>Wine Press</u>\n" .
            "🍷 Deposit 1 - 300 TRX\n" .
            "🍷 Paid 12 hours later\n" .
            "🍷 135% returns after 12 hours\n\n" .
            "🥤 <u>Soda Press</u>\n" .
            "🥤 Deposit 300 - 800 TRX\n" .
            "🥤 Paid 6 hours later\n" .
            "🥤 135% returns after 6 hours\n\n" .
            "🍾 <u>Seigniorage Yields</u>\n" .
            "🍾 Deposit 800 - 2000 TRX\n" .
            "🍾 Paid 3 hours later\n" .
            "🍾 135% returns after 3 hours\n\n" .
            "🍇 <u>X-Grapes Farm</u>\n" .
            "🍇 Deposit 2000 TRX and more\n" .
            "🍇 Paid 1 hour later\n" .
            "🍇 135% returns after 1 hour\n\n" .
            "Select one of the currency below, and you will receive your unique deposit address. " .
            "Each user deposit address is unique to you only. All deposits are automatically processed into the farms, " .
            "please <u>wait up to 30 minutes</u> for confirmation.";

        $depositMenu = [
            'keyboard' => [
                [['text' => '🏝️ Deposit Promotion']],
                [['text' => '💻 Yield Calculator']],
                [['text' => 'Back 🍇']],
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => false,
            'selective'         => false,
        ];

        $this->telegram->sendMessage($chatId, $msg1, ['reply_markup' => $depositMenu]);

        $msg2 = "Select a currency for your deposit from the options below. Deposits are processed automatically. " .
            "Please generate a new request each time before initiating a deposit.\n\n" .
            "🔗 <b>Quick Commands:</b>\n" .
            "/promotions - See available promotions.\n" .
            "/vault  - Unlock extra bonuses.";

        $coins  = OxaPayService::DEPOSIT_COINS;
        $rows   = [];
        $rows[] = [['text' => 'TRX', 'callback_data' => 'deposit_trx']];
        $others = array_values(array_filter($coins, fn($c) => $c !== 'TRX'));
        foreach (array_chunk($others, 4) as $chunk) {
            $rows[] = array_map(fn($coin) => [
                'text'          => $coin,
                'callback_data' => 'deposit_' . strtolower($coin),
            ], $chunk);
        }

        $this->telegram->sendMessage($chatId, $msg2, ['reply_markup' => ['inline_keyboard' => $rows]]);

        $completedDeposits = Deposit::where('user_id', $user->id)
            ->where('status', 'success')
            ->where('credited', true)
            ->count();
        if ($completedDeposits === 1) {
            $this->telegram->sendMessage(
                $chatId,
                "⭐ <i>Receive <u><b>180% of your deposit</b></u> on your <u><b>SECOND DEPOSIT</b></u> of at least 300 TRX! Bonus will be automatically added to your investment. 🎉</i>"
            );
        }
    }

    // ── Deposit callback: coin tapped on inline keyboard ─────────────────

    private function handleDepositCoinCallback(
        User $user, string $callbackId, int $chatId, string $data, ?int $messageId = null
    ): void {
        $coin = strtoupper(substr($data, strlen('deposit_')));

        if (!in_array($coin, OxaPayService::DEPOSIT_COINS)) {
            $this->telegram->answerCallbackQuery($callbackId, 'This coin is currently unavailable.');
            return;
        }

        $this->telegram->answerCallbackQuery($callbackId);

        if ($messageId) {
            $this->telegram->deleteMessage($chatId, $messageId);
        }

        $this->clearUserState((string) $user->telegram_id);

        Log::info('Deposit flow started', [
            'telegram_id' => $user->telegram_id,
            'selected_coin' => $coin,
        ]);

        if (!$this->oxaPay->isCoinSupported($coin)) {
            Log::warning('Deposit coin is not supported by OxaPay active currency list', [
                'telegram_id' => $user->telegram_id,
                'selected_coin' => $coin,
            ]);
            $this->telegram->sendMessage($chatId, "{$coin} deposits are temporarily unavailable. Please try another coin.");
            return;
        }

        $processingResp = $this->telegram->sendMessage($chatId, 'Processing deposit request...');
        $processingMsgId = $processingResp['result']['message_id'] ?? null;
        usleep(1000000);

        $network = $this->oxaPay->getNetworkForCurrency($coin);

        if (!$this->oxaPay->getMerchantApiKey()) {
            if ($processingMsgId) {
                $this->telegram->deleteMessage($chatId, $processingMsgId);
            }
            Log::error('OxaPay API key missing or not loaded.', [
                'telegram_id' => $user->telegram_id,
                'coin' => $coin,
            ]);
            $this->telegram->sendMessage($chatId, 'Unable to generate deposit address. OxaPay API key is missing.');
            return;
        }

        $callbackUrl = $this->oxaPay->getCallbackUrl();
        if (!$callbackUrl) {
            if ($processingMsgId) {
                $this->telegram->deleteMessage($chatId, $processingMsgId);
            }
            Log::error('Public URL is missing. Cannot create OxaPay callback URL.', [
                'telegram_id' => $user->telegram_id,
                'coin' => $coin,
            ]);
            $this->telegram->sendMessage($chatId, 'Unable to generate deposit address. Public callback URL is missing.');
            return;
        }

        if ($coin === 'USDT') {
            $this->handleUsdtMultiNetworkDeposit($user, $chatId, $processingMsgId, $callbackUrl);
            return;
        }

        $reference = 'dep_' . strtolower($coin) . '_' . $user->telegram_id . '_' . Str::lower(Str::random(10));

        Log::info('Deposit record create started', [
            'telegram_id'  => $user->telegram_id,
            'coin'         => $coin,
            'reference'    => $reference,
            'callback_url' => $callbackUrl,
        ]);

        $deposit = Deposit::create([
            'user_id'          => $user->id,
            'telegram_id'      => (string) $user->telegram_id,
            'amount'           => 0,
            'currency'         => 'TRX',
            'pay_currency'     => $coin,
            'duration_text'    => '24 hours',
            'status'           => 'pending',
            'reference'        => $reference,
            'payment_provider' => 'oxapay',
            'metadata'         => [
                'selected_coin' => $coin,
                'network'       => $network,
                'callback_url'  => $callbackUrl,
            ],
        ]);

        try {
            $result = $this->oxaPay->createStaticAddress($deposit);

            $displayNetwork = $result['network'] ?? $network;

            $deposit->update([
                'oxapay_track_id'     => $result['track_id'] ?? null,
                'oxapay_address'      => $result['address'] ?? null,
                'oxapay_qr_code'      => $result['qr_code'] ?? null,
                'oxapay_raw_response' => $result['raw'],
                'metadata'            => array_merge($deposit->metadata ?? [], [
                    'oxapay_status'          => 'created',
                    'parsed_address_present' => !empty($result['address']),
                    'network'                => $displayNetwork,
                ]),
            ]);

            if ($processingMsgId) {
                $this->telegram->deleteMessage($chatId, $processingMsgId);
            }

            Log::info('Static-address deposit created', [
                'deposit_id'      => $deposit->id,
                'reference'       => $reference,
                'track_id'        => $result['track_id'] ?? null,
                'address_present' => !empty($result['address']),
            ]);

            $baseMinTrx   = 1.2;
            $rate         = $this->oxaPay->getCoinRateVsTrx($coin);
            $minPayAmount = $rate > 0 ? round($baseMinTrx * $rate, 8) : 0.0;

            $message =
                "<blockquote>Investment Plan Deposit Instructions</blockquote>\n\n" .
                "To participate in this investment plan, please <i>transfer the amount you wish to invest</i> to the following wallet address. It's important to note that there are minimum and maximum deposit limits.\n\n" .
                "<b>Important Notice:</b> <i>We are not liable for deposits made in incorrect currencies.</i> Ensure you deposit in the specified currency.\n\n" .
                "<b>Conversion Rate and Minimum Deposit:</b>\n" .
                number_format($rate, 8, '.', '') . " {$coin} = 1 TRX\n\n" .
                "<b>Minimum Investment:</b>\n" .
                number_format($baseMinTrx, 8, '.', '') . " TRX equivalent\n\n" .
                "<b>Deposit Network:</b>\n" .
                "{$displayNetwork}\n\n" .
                "<b>Deposit Confirmation:</b>\n" .
                "Your deposit will be <i>automatically recognized</i> by our system within 30 minutes of the transaction.\n\n" .
                "<b>Need Assistance?</b>\n" .
                "If you encounter any issues or have queries, please contact our support team by sending a message to /supportchat.\n\n" .
                "Please ensure you send a minimum of <b><u>" . number_format($minPayAmount, 8, '.', '') . " {$coin}</u></b>.\n" .
                "Deposits below this amount will not be recognized.";

            $this->telegram->sendMessage($chatId, $message);
            $this->telegram->sendMessage($chatId, "Deposit Wallet Address ({$coin} - {$displayNetwork}):\n<code>{$result['address']}</code>");

        } catch (\Throwable $e) {
            Log::error('OxaPay static-address deposit failed', [
                'deposit_id' => $deposit->id,
                'reference'  => $reference,
                'coin'       => $coin,
                'error'      => $e->getMessage(),
                'trace'      => $e->getTraceAsString(),
            ]);

            $deposit->update([
                'status'   => 'failed',
                'metadata' => array_merge($deposit->metadata ?? [], [
                    'oxapay_error' => $e->getMessage(),
                    'failed_at'    => now()->toDateTimeString(),
                ]),
            ]);

            if ($processingMsgId) {
                $this->telegram->deleteMessage($chatId, $processingMsgId);
            }

            $this->telegram->sendMessage($chatId, "⚠️ We're having trouble connecting to the payment processor right now. Please try again in a moment. If the issue persists, contact support via /supportchat.");
        }
    }

    private function handleUsdtMultiNetworkDeposit(
        User $user,
        int $chatId,
        ?int $processingMsgId,
        string $callbackUrl
    ): void {
        $addresses         = [];
        $createdDepositIds = [];

        try {
            foreach ($this->oxaPay->getUsdtDepositNetworks() as $label => $network) {
                $reference = 'dep_usdt_' . strtolower($label) . '_' . $user->telegram_id . '_' . Str::lower(Str::random(10));

                $deposit = Deposit::create([
                    'user_id'          => $user->id,
                    'telegram_id'      => (string) $user->telegram_id,
                    'amount'           => 0,
                    'currency'         => 'TRX',
                    'pay_currency'     => 'USDT',
                    'duration_text'    => '24 hours',
                    'status'           => 'pending',
                    'reference'        => $reference,
                    'payment_provider' => 'oxapay',
                    'metadata'         => [
                        'selected_coin' => 'USDT',
                        'network_label' => $label,
                        'network'       => $network,
                        'callback_url'  => $callbackUrl,
                    ],
                ]);

                $result = $this->oxaPay->createStaticAddress($deposit, $network);

                $deposit->update([
                    'oxapay_track_id'     => $result['track_id'] ?? null,
                    'oxapay_address'      => $result['address'] ?? null,
                    'oxapay_qr_code'      => $result['qr_code'] ?? null,
                    'oxapay_raw_response' => $result['raw'],
                    'metadata'            => array_merge($deposit->metadata ?? [], [
                        'oxapay_status'          => 'created',
                        'parsed_address_present' => !empty($result['address']),
                        'network'                => $result['network'] ?? $network,
                    ]),
                ]);

                $addresses[$label]    = (string) $result['address'];
                $createdDepositIds[]  = $deposit->id;
            }

            if ($processingMsgId) {
                $this->telegram->deleteMessage($chatId, $processingMsgId);
            }

            $baseMinTrx  = 1.2;
            $usdtRate    = $this->oxaPay->getCoinRateVsTrx('USDT');
            $minUsdt     = $usdtRate > 0 ? round($baseMinTrx * $usdtRate, 8) : 0.0;

            Log::info('USDT static-address deposits created', [
                'telegram_id' => $user->telegram_id,
                'deposit_ids' => $createdDepositIds,
                'networks'    => array_keys($addresses),
                'min_trx'     => $baseMinTrx,
                'min_usdt'    => $minUsdt,
            ]);

            $message =
                "<blockquote>Investment Plan Deposit Instructions</blockquote>\n\n" .
                "To participate in this investment plan, please <i>transfer the amount you wish to invest</i> to one of the following wallet addresses. It's important to note that there are minimum and maximum deposit limits.\n\n" .
                "<b>Important Notice:</b> <i>We are not liable for deposits made in incorrect currencies.</i> Ensure you deposit in USDT using one of the listed networks.\n\n" .
                "<b>Conversion Rate and Minimum Deposit:</b>\n" .
                number_format($usdtRate, 8, '.', '') . " USDT = 1 TRX\n\n" .
                "<b>Minimum Investment:</b>\n" .
                number_format($baseMinTrx, 8, '.', '') . " TRX equivalent\n\n" .
                "<b>Deposit Confirmation:</b>\n" .
                "Your deposit will be <i>automatically recognized</i> by our system within 30 minutes of the transaction.\n\n" .
                "<b>Need Assistance?</b>\n" .
                "If you encounter any issues or have queries, please contact our support team by sending a message to /supportchat.\n\n" .
                "Please ensure you send a minimum of <b><u>" . number_format($minUsdt, 8, '.', '') . " USDT</u></b>.\n" .
                "Deposits below this amount will not be recognized.";

            $this->telegram->sendMessage($chatId, $message);

            $walletMessage = "Deposit Wallet Addresses (USDT):\n";
            foreach ($addresses as $label => $address) {
                $walletMessage .= "\n<b>{$label}:</b>\n<code>{$address}</code>\n";
            }

            $this->telegram->sendMessage($chatId, trim($walletMessage));
        } catch (\Throwable $e) {
            Log::error('USDT static-address deposit generation failed', [
                'telegram_id'         => $user->telegram_id,
                'created_deposit_ids' => $createdDepositIds,
                'error'               => $e->getMessage(),
                'trace'               => $e->getTraceAsString(),
            ]);

            if ($processingMsgId) {
                $this->telegram->deleteMessage($chatId, $processingMsgId);
            }

            $this->telegram->sendMessage($chatId, "⚠️ We're having trouble connecting to the payment processor right now. Please try again in a moment. If the issue persists, contact support via /supportchat.");
        }
    }

    private function clearUserState(string $telegramId): void
    {
        BotState::where('telegram_id', $telegramId)->delete();
    }

    private function handleDepositPromotion(int $chatId): void
    {
        // Message 1
        $this->telegram->sendMessage($chatId,
            "<b>Available Deposit Promotions</b>\n" .
            "This page lists our current deposit promotions and their bonuses."
        );

        // Message 2
        $this->telegram->sendMessage($chatId,
            "<u>Promotion #1</u>\n" .
            "➖ <b>Minimum Deposit:</b> 3500 TRX\n" .
            "➕ <b>Maximum Deposit:</b> Unlimited TRX\n" .
            "🎁 <b>Deposit Bonus:</b> 300% of deposit"
        );

        // Message 3
        $this->telegram->sendMessage($chatId,
            "For example, if you deposit 3500 TRX, you will receive 14000 TRX in your investment account."
        );
    }

    private function handleYieldCalculator(int $chatId): void
    {
        cache()->put("yield_calc_{$chatId}", true, now()->addMinutes(10));

        $keyboard = [
            'keyboard' => [
                [['text' => '🏝️ Deposit Promotion']],
                [['text' => '💻 Yield Calculator']],
                [['text' => 'Back 🍇']],
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => false,
            'selective'         => false,
        ];

        $this->telegram->sendMessage(
            $chatId,
            "<b>Investment Performance Calculator</b>\n" .
            "<i>Use this investment calculator to estimate how much your investment could grow over time.</i>\n\n" .
            "<u>How to Use the Investment Calculator?</u>\n" .
            "1️⃣ <b>Initial Investment:</b> Start by entering the amount you're planning to invest initially.\n\n" .
            "2️⃣ <b>Anticipate Returns:</b> After input, the calculator will display your expected returns based on various factors, giving you an idea of how your investment might fare.\n\n" .
            "3️⃣ <b>Time to Profit:</b> Get insights on when you might see your first profit, helping you plan your financial roadmap.\n\n" .
            "4️⃣ <b>Final Rate of Return:</b> To wrap it up, the calculator will also provide an expected final rate of return, shedding light on the overall performance of your investment.\n\n" .
            "<b>Send the amount of TRX you wish to deposit to see the expected returns.</b>",
            ['reply_markup' => $keyboard]
        );
    }

    private function handleYieldCalculatorInput(int $chatId, float $amount): void
    {
        $calc = $this->investmentService->getYieldCalculation($amount);

        if (!$calc) {
            $this->telegram->sendMessage($chatId,
                "❌ No plan found for <code>" . number_format($amount, 2) . " TRX</code>.\n\n" .
                "Minimum deposit is 1 TRX."
            );
            return;
        }

        $fmt = fn(float $n): string => rtrim(rtrim(number_format($n, 8), '0'), '.');

        $plan            = $calc['plan'];
        $isPromotion     = $calc['is_promotion'];
        $durationH       = (int) $calc['duration_hours'];
        $days            = rtrim(rtrim(number_format($durationH / 24, 4), '0'), '.');
        $deposit         = $fmt($calc['deposit_amount']);
        $invested        = $fmt($calc['invested_amount']);
        $bonus           = $fmt($calc['invested_amount'] - $calc['deposit_amount']);
        $payout          = $fmt($calc['total_payout']);
        $returnPct       = number_format((float) $plan->return_percent, 0);
        $dailyPct        = number_format((float) $plan->daily_display_percent, 0);

        // When promotion applies, all math is based on the total invested amount
        $displayDeposit  = $isPromotion ? $invested : $deposit;
        $displayProfit   = $isPromotion
            ? $fmt($calc['total_payout'] - $calc['invested_amount'])
            : $fmt($calc['profit']);

        $text  = "<b>Investment Performance Calculator</b>\n\n";

        if ($isPromotion) {
            $text .= "🎁 <u>Deposit Promotion Bonus Applied!</u>\n";
            $text .= "Your deposit qualifies for the <b>300% bonus promotion</b>.\n";
            $text .= "➕ <b>Your Deposit:</b> {$deposit} TRX\n";
            $text .= "🎀 <b>Bonus Credited:</b> +{$bonus} TRX <i>(300% of deposit)</i>\n";
            $text .= "💼 <b>Total Invested:</b> {$invested} TRX\n\n";
        }

        $text .= "💰 <u>Investment Details</u>\n";
        $text .= "<b>Deposit Amount:</b> {$displayDeposit} TRX\n";
        $text .= "<b>Investment Plan:</b> {$returnPct}% return in {$days} day(s)\n";
        $text .= "<b>Total Payout:</b> {$payout} TRX\n\n";

        $text .= "⏰ <u>Payment Schedule</u>\n";
        $text .= "<b>Return Rate:</b> {$dailyPct}% daily\n";
        $text .= "<b>Payment Timing:</b> After {$durationH} hours\n";
        $text .= "<b>Total Payment:</b> {$payout} TRX credited to your account after {$days} days\n\n";

        $text .= "🗒️ <u>Profit Summary</u>\n";
        $text .= "<b>Deposit:</b> You invest {$displayDeposit} TRX.\n";
        $text .= "<b>Return:</b> After {$days} days, you receive {$payout} TRX.\n";
        $text .= "<b>Profit:</b> You earn {$displayProfit} TRX (since {$payout} TRX - {$displayDeposit} TRX = {$displayProfit} TRX).\n";
        $text .= "<b>Return Rate:</b> You get a {$returnPct}% return on your investment daily for {$days} days.";

        $this->telegram->sendMessage($chatId, $text);
    }

    private function handleBack(int $chatId): void
    {
        cache()->forget("yield_calc_{$chatId}");
        cache()->forget("pagination_context_{$chatId}");
        $this->showMainMenu($chatId);
    }

    private function isBackCommand(string $text): bool
    {
        $normalized = preg_replace('/[\p{Cf}\x{00A0}]/u', '', trim($text)) ?? trim($text);
        return preg_match('/^back\s*🍇?$/iu', $normalized) === 1;
    }

    private function handleGlobalCommand(User $user, int $chatId, string $text, array $message): void
    {
        $command = strtolower((string) strtok($text, " \t\r\n"));
        $command = preg_replace('/@[^\s]+$/', '', $command) ?? $command;

        if (str_starts_with($text, '/reply ')) {
            $this->handleAdminReplyCommand($user, $chatId, $text);
            return;
        }

        switch ($command) {
            case '/dailyquests': $this->handleDailyQuests($user,$chatId); return;
            case '/deposit': $this->handleDeposit($user,$chatId); return;
            case '/balance': $this->handleMyAccount($user,$chatId); return;
            case '/reinvest': $this->handleReinvest($user,$chatId); return;
            case '/validate': $this->handleValidate($chatId); return;
            case '/supportchat': $this->handleContactUs($user,$chatId); return;
            case '/premium': $this->handlePremium($user,$chatId); return;
            case '/piggybank': $this->handlePiggyBank($user,$chatId); return;
            case '/luckydraw': case '/lucky_draw': $this->handleLuckyDraw($user,$chatId); return;
            case '/mytickets': $this->handleMyLuckyTickets($user,$chatId); return;
            case '/luckydraw_howtoplay': $this->handleLuckyDrawHowToPlay($chatId); return;
            case '/investment_history': $this->handleInvestmentHistory($user,$chatId); return;
            case '/withdrawal_history': $this->handleWithdrawalHistory($user,$chatId); return;
            case '/transaction_history': $this->handleTransactionHistory($user,$chatId); return;
            case '/getredpackets': $this->handleGetRedPackets($user,$chatId); return;
            case '/sendredpackets': $this->handleSendRedPackets($user,$chatId); return;
            case '/promotion': $this->handleDepositPromotion($chatId); return;
            case '/vault': $this->handleVaultCommand($user,$chatId); return;
            case '/treasury': $this->handleTreasuryCommand($user,$chatId); return;
            case '/referral': case '/invite': $this->handleReferEarn($user,$chatId); return;
            case '/tips': $this->handleTips($chatId); return;
            case '/boost': $this->handleBoost($user,$chatId,0); return;
            case '/admin':
                if((string)$user->telegram_id===(string)config('treasury.telegram_admin_id')&&(string)$chatId===(string)config('treasury.telegram_admin_id'))$this->showWithdrawalAdminMenu($chatId);
                else $this->showMainMenu($chatId);
                return;
            default: $this->showMainMenu($chatId); return;
        }
    }

    private function handleBalance(User $user, int $chatId): void
    {
        $active=(float)Investment::where('user_id',$user->id)->where('status','pending')->sum('amount');
        $profit=(float)Transaction::where('user_id',$user->id)->where('type','investment_payout')->sum('amount');
        $affiliate=(float)Transaction::where('user_id',$user->id)->where('type','referral_commission')->sum('amount');
        $withdrawn=(float)Withdrawal::where('user_id',$user->id)->whereIn('status',['approved','paid'])->sum('amount');
        $this->telegram->sendMessage($chatId,
            "💰 <b>Your Balance</b>\n\n" .
            "<b>Withdrawable Balance:</b> " . $this->formatTrx((float)$user->balance) . " TRX\n" .
            "<b>Active Investments:</b> " . $this->formatTrx($active) . " TRX\n" .
            "<b>Total Profit:</b> " . $this->formatTrx($profit) . " TRX\n" .
            "<b>Total Affiliate Bonus:</b> " . $this->formatTrx($affiliate) . " TRX\n" .
            "<b>Total Withdrawn:</b> " . $this->formatTrx($withdrawn) . " TRX"
        );
    }

    private function handleTreasuryCommand(User $user,int $chatId):void
    {
        if((string)$user->telegram_id!==(string)config('treasury.telegram_admin_id')){$this->showMainMenu($chatId);return;}
        $summary=app(TreasuryService::class)->summary();$snapshot=$summary['snapshot'];
        $balance=((int)($snapshot?->balance_sun??0))/1000000;$rate=(float)$summary['trx_usdt_rate'];$value=$balance*$rate;
        $address=htmlspecialchars((string)config('treasury.address'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $this->telegram->sendMessage($chatId,"<b>TRX Balance</b>\n\n<b>Balance:</b> {$this->formatTrx($balance)} TRX\n<b>Value:</b> ".number_format($value,2,'.',',')." USDT\n<b>Rate:</b> 1 TRX = {$this->formatTrx($rate)} USDT\n<b>Address:</b> <code>{$address}</code>");
    }

    private function handleVaultCommand(User $user,int $chatId,?string $callbackId=null): void
    {
        if($callbackId)$this->telegram->answerCallbackQuery($callbackId);
        $vault=app(VaultService::class)->account($user);
        $locked=$this->formatTrx((float)$vault->locked_trx);$ready=$this->formatTrx((float)$vault->ready_to_claim_trx);
        $text="💎 <b>Your Vault</b> 💎\nFor every deposit, we will give you <b>200% EXTRA BONUS</b> as locked tokens. These tokens can be unlocked through reinvestments.\n\n<blockquote>🔒 Locked TRX: {$locked} TRX\n🟢 Ready to Claim: {$ready} TRX</blockquote>\n\n💡 <b>How to Unlock TRX?</b>\nLocked TRX is earned through new deposits. Unlocking it is simple!\nEvery time you reinvest, a portion of the locked TRX will be unlocked.\n\n<blockquote><b>Formula:</b>\n🔒 Unlock amount = Reinvest amount × 25%</blockquote>\n\n💡 <b>How to Claim TRX?</b>\nAs you reinvest, your TRX treasure box fills with unlocked TRX.\n\n👉 Click ‘Claim’, and the unlocked TRX will be transferred directly to your TRX balance.";
        $this->telegram->sendMessage($chatId,$text,['reply_markup'=>['inline_keyboard'=>[[['text'=>"🏦 Claim {$ready} TRX",'callback_data'=>'vault_claim']]]]]);
    }

    private function handleVaultClaim(User $user,int $chatId,string $callbackId):void
    {
        $result=app(VaultService::class)->claim($user);$this->telegram->answerCallbackQuery($callbackId,$result['claimed']?'Vault claimed.':'');
        if(!$result['claimed']){$this->telegram->sendMessage($chatId,'⚠️ You have no unlocked TRX to claim at the moment.');return;}
        $amount=$this->formatTrx($result['amount']);$balance=$this->formatTrx($result['balance']);
        $this->telegram->sendMessage($chatId,"✅ You have successfully claimed <b>{$amount} TRX!</b>\n\n💰 Your new balance is: <b>{$balance} TRX.</b>");
    }

    private function formatTrx(float $amount):string
    {
        $formatted=rtrim(rtrim(number_format($amount,8,'.',''),'0'),'.');return $formatted===''?'0':$formatted;
    }

    private function handleReinvest(User $user, int $chatId): void
    {
        if (round((float) $user->balance + (float) $user->promotional_points, 8) <= 0) {
            $this->telegram->sendMessage($chatId, '❌ You have no balance to reinvest. Please deposit first.');
            return;
        }
        BotState::updateOrCreate(
            ['telegram_id' => (string) $user->telegram_id],
            [
                'user_id' => $user->id,
                'state' => 'awaiting_reinvest_amount',
                'data' => null,
                'expires_at' => now()->addMinutes(10),
            ]
        );
        $this->investmentService->showReinvest($user, $chatId);
    }

    private function handleReinvestAmountInput(User $user, int $chatId, string $text): void
    {
        $this->clearUserState((string) $user->telegram_id);
        $this->investmentService->handleReinvestAmount($user, (float) $text, $chatId);
    }

    private function handleTips(int $chatId): void
    {
        $text = "<blockquote>🚨🚨 Investment Strategy Guide 🚨🚨</blockquote>\n" .
            "Explore income generation through our automated trading bots by starting with a modest investment of 30 to 50 TRX. " .
            "Withdraw profits daily to your wallet for steady earnings. " .
            "However, the real potential lies in leveraging our multilevel marketing system.\n\n" .
            "<blockquote>🌟 Multilevel Marketing: Your Path to Unlimited Daily Income</blockquote>\n" .
            "For example, referral bonuses are tiered: 20% for level 1, 10% for level 2, and 5% for level 3.\n\n" .
            "<b>How Does It Work?</b>\n" .
            "You start by inviting 10 people (Level 1). Each of these people invites another 10 (that's 10x10), making 100 people at Level 2. " .
            "Now, each of these 100 people invites 10 more (100x10), leading to 1,000 people at Level 3. It's a growing network!\n\n" .
            "<u>🌐 Earnings Breakdown</u>\n" .
            "Level 1️⃣: 10 users x 50 TRX = 500 TRX (20% bonus = 100 TRX)\n" .
            "Level 2️⃣: 100 users x 50 TRX = 5000 TRX (10% bonus = 500 TRX)\n" .
            "Level 3️⃣: 1000 users x 50 TRX = 50000 TRX (5% bonus = 2500 TRX)\n\n" .
            "<blockquote>🤑 3100 TRX, achieved by initially recruiting just 10 users!</blockquote>\n\n" .
            "<blockquote><i>✅ Withdraw this 3100 TRX bonus immediately to your wallet!</i></blockquote>\n" .
            "There's no need for large investments; a small deposit of 50 TRX is something everyone can afford.\n\n" .
            "Spread the word for mutual benefit! 😃 Everyone profits!\n\n" .
            "This method offers a sustainable way to earn with minimal risk. Share this strategy now!";

        $this->telegram->sendMessage($chatId, $text);
    }

    private function handleTipsCallback(string $callbackId, int $chatId): void
    {
        $this->telegram->answerCallbackQuery($callbackId);
        $this->handleTips($chatId);
    }

    private function handleReferralTutorialCallback(string $callbackId, int $chatId): void
    {
        $this->telegram->answerCallbackQuery($callbackId);

        $text  = "<blockquote>Boost Your Experience with Our Referral System! 🚀</blockquote>\n\n";
        $text .= "We're thrilled to have you as a part of our community! Did you know that you can amplify your benefits by inviting your friends to join us? Our referral system is not just about expanding our community, but also about rewarding you in real-time for your efforts!\n\n";

        $text .= "<blockquote>🌟 Why Use Our Referral System? 🌟</blockquote>\n\n";

        $text .= "1️⃣ <b>Immediate Welcome Bonus:</b> Every time someone joins using your referral link, you earn an instant welcome bonus.\n\n";

        $text .= "2️⃣ <b>Earn on Their Deposits:</b> Whenever your referred friend makes a deposit, you receive a bonus from it.\n\n";

        $text .= "3️⃣ <b>Flexible Withdrawal Options with Boosted Limits:</b> Upon receiving a bonus, for example for 100TRX referral bonus, you have options! You can choose to:\n";
        $text .= "✔️ Withdraw the entire 100TRX immediately.\n";
        $text .= "✔️ Or, withdraw 50TRX and reinvest the remaining 50TRX, which then boosts your withdrawal limit to 150TRX, allowing you to maximize your benefits over time.\n\n";

        $text .= "4️⃣ <b>Automatic Processing:</b> All bonuses are processed immediately, so you don't have to wait to enjoy your rewards.\n\n";

        $text .= "<blockquote>❓ FAQs</blockquote>\n\n";
        $text .= "Q: 🤔 <b>How many friends can I refer?</b>\n";
        $text .= "A: 🎉 There's no limit! Invite as many friends as you'd like.\n\n";
        $text .= "Q: 🕒 <b>When will I receive my rewards?</b>\n";
        $text .= "A: ⚡ Bonuses are processed immediately once your friend signs up and/or makes a deposit.\n\n";
        $text .= "Q: 🎁 <b>Can I use my rewards in conjunction with other offers?</b>\n";
        $text .= "A: 👍 Absolutely! Your referral rewards can be combined with other ongoing promotions.";

        $this->telegram->sendMessage($chatId, $text);
    }

    private function handleCancelReinvest(string $callbackId, int $chatId): void
    {
        $this->telegram->answerCallbackQuery($callbackId, 'Reinvestment cancelled.');
        $this->telegram->sendMessage($chatId, '❌ Reinvestment cancelled.');
    }

    private function handleWithdrawal(User $user, int $chatId): void
    {
        $backKeyboard = [
            'keyboard'        => [[['text' => 'Back 🍇']]],
            'resize_keyboard' => true,
        ];

        if ($user->wallet_address && hash_equals((string) config('treasury.address'), trim((string) $user->wallet_address))) {
            $this->telegram->sendMessage(
                $chatId,
                "❌ <b>Withdrawal Wallet Must Be Changed</b>\n\n" .
                "Your saved wallet is the Grapes Finance treasury address. TRON does not allow a wallet to send TRX to itself.\n\n" .
                "Open <b>🍍 My Account → ⚙️ Set Wallet</b> and save a different personal TRX wallet before withdrawing.",
                ['reply_markup' => $backKeyboard]
            );
            return;
        }

        $result = $this->withdrawalService->checkWithdrawalEligibility($user);
        $cfg    = $result['cfg'];
        $errors = $result['errors'];
        $data   = $result['data'];

        if (in_array('withdrawals_disabled', $errors)) {
            $this->telegram->sendMessage(
                $chatId,
                "<b>🔒 Withdrawals Disabled\n\nWithdrawals are currently disabled. Please check back later.</b>",
                ['reply_markup' => $backKeyboard]
            );
            return;
        }

        if (in_array('insufficient_funds', $errors)) {
            $this->telegram->sendMessage(
                $chatId,
                "⚠️ <b>INSUFFICIENT FUNDS</b>\n" .
                "<b>Please be advised that a minimum balance of {$data['min_withdrawal']} TRX is necessary to facilitate a withdrawal.</b>",
                ['reply_markup' => $backKeyboard]
            );
            return;
        }

        if (in_array('low_affiliate_count', $errors)) {
            $affiliateCount = $data['affiliate_count'];
            $required       = $cfg['required_affiliate_count'];
            $this->telegram->sendMessage(
                $chatId,
                "<b>⚠️ Low Referral Count\n" .
                "You need at least {$required} referrals to unlock withdrawals.\n" .
                "🌀 Current referrals: {$affiliateCount} / {$required}</b>",
                ['reply_markup' => $backKeyboard]
            );
            return;
        }

        // Get affiliate count (not returned by calculateWithdrawalLimit)
        $affiliateCount = Referral::where('referrer_id', $user->id)->where('level', 1)->count();

        // Activation gate — all-time deposits have not yet reached the required minimum
        if (in_array('insufficient_deposits', $errors)) {
            $requiredDeposit   = (float) $data['required_deposit'];
            $totalDeposits     = (float) $data['total_deposits'];
            $affiliateEarnings = (float) $data['affiliate_earnings'];
            $requiredEarnings  = (float) $cfg['affiliate_boost_required'];

            $msg =
                "🔐 <b>To activate the withdrawal feature, kindly follow the required steps:</b>\n\n" .
                "💳 Deposit at least " . number_format($requiredDeposit, 2) . " TRX\n" .
                "🌀 Status: " . number_format($totalDeposits, 2) . " TRX / " . number_format($requiredDeposit, 2) . " TRX\n\n" .
                "💡 Want to withdraw without making any deposits yourself? You can unlock free withdrawal limits by either having " .
                number_format($requiredEarnings, 2) . " TRX in affiliate deposits or by becoming a premium user.\n\n" .
                "🌀 <b>Affiliate Earnings:</b> " . number_format($affiliateEarnings, 2) . " TRX / " . number_format($requiredEarnings, 2) . " TRX\n" .
                "----- OR -----\n" .
                "Subscribe to <b>/premium</b> to unlock all requirements.";

            $this->setWithdrawalState($user, 'withdrawal_limit_gate', []);
            $this->telegram->sendMessage($chatId, $msg, ['reply_markup' => $backKeyboard]);
            return;
        }

        // Limit exhausted — deposits are fine but remaining limit is used up
        if (in_array('limit_exhausted', $errors)) {
            $hasWithdrawalHistory = Withdrawal::where('user_id', $user->id)->exists();

            if ($hasWithdrawalHistory) {
                $msg = $this->buildExhaustedWithdrawalLimitMessage($data, $cfg);

                $this->setWithdrawalState($user, 'withdrawal_limit_gate', []);
                $this->telegram->sendMessage($chatId, $msg, ['reply_markup' => $backKeyboard]);
                return;
            }

            $requiredDeposit   = (float) $this->settings->get('withdrawal_required_deposit', 20);
            $totalDeposits     = (float) $data['total_deposits'];
            $affiliateEarnings = (float) $data['affiliate_earnings'];
            $requiredEarnings  = (float) $cfg['affiliate_boost_required'];

            $msg =
                "🔐 <b>To activate the withdrawal feature, kindly follow the required steps:</b>\n\n" .
                "💳 Deposit at least " . number_format($requiredDeposit, 2) . " TRX\n" .
                "🌀 Status: " . number_format($totalDeposits, 2) . " TRX / " . number_format($requiredDeposit, 2) . " TRX\n\n" .
                "💡 Want to withdraw without making any deposits yourself? You can unlock free withdrawal limits by either having " .
                number_format($requiredEarnings, 2) . " TRX in affiliate deposits or by becoming a premium user.\n\n" .
                "🌀 <b>Affiliate Earnings:</b> " . number_format($affiliateEarnings, 2) . " TRX / " . number_format($requiredEarnings, 2) . " TRX\n" .
                "----- OR -----\n" .
                "Subscribe to <b>/premium</b> to unlock all requirements.";

            $this->setWithdrawalState($user, 'withdrawal_limit_gate', []);
            $this->telegram->sendMessage($chatId, $msg, ['reply_markup' => $backKeyboard]);
            return;
        }

        // Returning user — remaining limit is above zero but below the minimum withdrawal amount
        if (in_array('low_withdrawal_limit', $errors)) {
            $remainingLimit = number_format((float) $data['remaining_withdrawal_limit'], 6);
            $minWithdrawal  = $cfg['min_withdrawal'];

            $this->telegram->sendMessage(
                $chatId,
                "🥤 <b>Low Withdrawal Limit</b>\n\n" .
                "🌀 <b>Withdrawable Limit:</b> {$remainingLimit} TRX\n\n" .
                "You need a minimum limit of <b>{$minWithdrawal} TRX</b> to withdraw\n\n" .
                "💡 To increase your withdrawal limit, use <b>/deposit</b> and make a new deposit.\n\n" .
                "Want to withdraw without limit! Subscribe to <b>/premium</b>.",
                ['reply_markup' => $backKeyboard]
            );
            return;
        }

        // Eligible — show limit + fee, then ask for amount
        $limitFmt = number_format((float) $data['remaining_withdrawal_limit'], 6);
        $fee      = (float) $data['fee'];
        $feeFmt   = (fmod($fee, 1.0) === 0.0) ? number_format($fee, 0) : number_format($fee, 2);

        $this->setWithdrawalState($user, 'awaiting_withdrawal_amount', [
            'remaining_limit' => $data['remaining_withdrawal_limit'],
            'fee'             => $data['fee'],
            'balance'         => $data['balance'],
            'min_withdrawal'  => $data['min_withdrawal'],
        ]);

        $this->telegram->sendMessage(
            $chatId,
            "🌀 <b>Limit:</b> {$limitFmt} TRX / <b>Fee:</b> {$feeFmt} TRX\n" .
            "Please send the amount you want to withdraw",
            ['reply_markup' => $backKeyboard]
        );
    }

    private function buildWithdrawalLimitMsg(array $data, array $cfg, int $affiliateCount, string $statusMsg): string
    {
        $totalDeposits     = number_format((float) $data['total_deposits'], 2);
        $totalLimit        = number_format((float) $data['total_withdrawal_limit'], 2);
        $remainingLimit    = number_format((float) $data['remaining_withdrawal_limit'], 2);
        $fee               = $data['fee'];
        $affiliateEarnings = number_format((float) $data['affiliate_earnings'], 2);
        $requiredEarnings  = number_format((float) $cfg['affiliate_boost_required'], 2);
        $requiredCount     = (int) $cfg['required_affiliate_count'];

        $totalWithdrawn = (float) ($data['total_withdrawn'] ?? 0);
        $limitPercent   = (float) ($cfg['limit_percent'] ?? 30);
        $divisor        = 1 + $limitPercent / 100;

        if ($totalWithdrawn > 0 && $divisor > 0) {
            $rawRequired     = $totalWithdrawn / $divisor;
            $requiredDeposit = number_format(max($rawRequired, (float) $data['total_deposits']), 2);
        } else {
            $requiredDeposit = $totalDeposits;
        }

        return
            "🔐 <b>Withdrawal Limit Status</b>\n\n" .
            "Your withdrawal access is controlled by your current withdrawal limit.\n\n" .
            "💰 <b>Total Deposits:</b> {$totalDeposits} TRX\n" .
            "📈 <b>Current Withdrawal Limit:</b> {$totalLimit} TRX\n" .
            "✅ <b>Withdrawable Limit:</b> {$remainingLimit} TRX\n" .
            "💸 <b>Withdrawal Fee:</b> {$fee} TRX\n\n" .
            "{$statusMsg}\n\n" .
            "━━━━━━━━━━━━━━━\n\n" .
            "💳 <b>Increase Your Limit</b>\n\n" .
            "Deposit more TRX to increase your withdrawal limit.\n\n" .
            "🌀 <b>Deposit Progress:</b> {$totalDeposits} TRX / {$requiredDeposit} TRX\n\n" .
            "💡 You can also increase your withdrawal access through affiliate activity.\n\n" .
            "🌀 <b>Affiliate Earnings:</b> {$affiliateEarnings} TRX / {$requiredEarnings} TRX\n" .
            "----- OR -----\n" .
            "🌀 <b>Affiliate Count:</b> {$affiliateCount} / {$requiredCount} affiliates\n\n" .
            "Use <b>/deposit</b> or tap <b>🍇 Deposit Grapes Finance</b> to deposit and increase your limit.\n\n" .
            "Want to remove this? Subscribe to <b>/premium</b> to unlock all requirements.";
    }

    // ── Withdrawal state: amount entry ───────────────────────────────────

    private function handleWithdrawalAmountInput(User $user, int $chatId, string $text, BotState $wState): void
    {
        $backKeyboard = [
            'keyboard'        => [[['text' => 'Back 🍇']]],
            'resize_keyboard' => true,
        ];

        $sd            = $wState->data ?? [];
        $remainingLimit = (float) ($sd['remaining_limit'] ?? 0);
        $fee           = (float) ($sd['fee'] ?? 2);
        $balance       = (float) ($sd['balance'] ?? 0);
        $minWithdrawal = (float) ($sd['min_withdrawal'] ?? 10);

        if (!$this->isNumeric($text) || (float) $text <= 0) {
            $this->telegram->sendMessage($chatId, "❌ Invalid amount. Please enter a positive number.", ['reply_markup' => $backKeyboard]);
            return;
        }

        $amountText = trim($text);
        $decimalPlaces = str_contains($amountText, '.')
            ? strlen(substr($amountText, strrpos($amountText, '.') + 1))
            : 0;

        if ($decimalPlaces > 6) {
            $example = number_format(floor((float) $amountText * 1_000_000) / 1_000_000, 6, '.', '');
            $this->telegram->sendMessage(
                $chatId,
                "❌ <b>Invalid Withdrawal Amount</b>\n\n" .
                "You entered <b>{$decimalPlaces} decimal places</b>.\n" .
                "TRX supports a maximum of <b>6 decimal places</b>.\n\n" .
                "Please enter the amount like this: <code>{$example}</code>",
                ['reply_markup' => $backKeyboard]
            );
            return;
        }

        $amount = (float) $text;

        if ($amount < $minWithdrawal) {
            $this->telegram->sendMessage($chatId, "❌ Amount is below the minimum withdrawal — <b>{$minWithdrawal} TRX</b>.", ['reply_markup' => $backKeyboard]);
            return;
        }

        if ($amount > $balance) {
            $this->telegram->sendMessage($chatId, "❌ Amount exceeds your balance of <b>" . number_format($balance, 8) . " TRX</b>.", ['reply_markup' => $backKeyboard]);
            return;
        }

        if ($amount > $remainingLimit) {
            $this->telegram->sendMessage($chatId, "❌ Amount exceeds your available withdrawal limit of <b>" . number_format($remainingLimit, 8) . " TRX</b>.", ['reply_markup' => $backKeyboard]);
            return;
        }

        $wallet = $user->wallet_address;

        if (!$wallet) {
            $this->clearUserState((string) $user->telegram_id);
            $this->telegram->sendMessage(
                $chatId,
                "⚠️ <b>Wallet Not Set</b>\n\n" .
                "You have not added a TRX withdrawal wallet to your account yet.\n\n" .
                "To proceed with withdrawals, please set your wallet address first.\n\n" .
                "👉 Go to <b>🍍 My Account → ⚙️ Set Wallet</b> to add your TRX wallet address."
            );
            return;
        }

        // Wallet is saved — create withdrawal directly without prompting again
        $this->clearUserState((string) $user->telegram_id);

        try {
            $withdrawal = $this->withdrawalService->createWithdrawalRequest($user, $amount, $wallet);
            SendWithdrawalAdminNotificationJob::dispatch($withdrawal->id);
            if ($user->isPremium()) ProcessWithdrawalJob::dispatch($withdrawal->id, 'premium_auto', (string) $user->telegram_id, (string) $chatId);

            $netAmount = number_format((float) $withdrawal->amount - (float) $withdrawal->fee, 8);

            $this->telegram->sendMessage(
                $chatId,
                "⏳ <b>Withdrawal Pending</b>\n\n" .
                "Your withdrawal request has been received and is now being processed.\n\n" .
                "💰 <b>Amount:</b> {$netAmount} TRX\n" .
                "🏦 <b>Wallet:</b> <code>{$withdrawal->wallet_address}</code>\n" .
                "🧾 <b>Reference:</b> {$withdrawal->reference}\n\n" .
                "Most withdrawals are processed within <b>15–30 minutes</b>. In some cases, it may take up to <b>12 hours</b>.\n\n" .
                "You will be notified once your withdrawal is completed."
            );
            $this->showMainMenu($chatId);

        } catch (\Throwable $e) {
            Log::error('Withdrawal request creation failed', ['error' => $e->getMessage(), 'user_id' => $user->id]);
            $this->telegram->sendMessage($chatId, $this->withdrawalCreationErrorMessage($e), ['reply_markup' => $backKeyboard]);
            $this->showMainMenu($chatId);
        }
    }

    // ── Withdrawal state: wallet entry ───────────────────────────────────

    private function handleWithdrawalWalletInput(User $user, int $chatId, string $text, BotState $wState): void
    {
        $backKeyboard = [
            'keyboard'        => [[['text' => 'Back 🍇']]],
            'resize_keyboard' => true,
        ];

        $wallet = trim($text);

        if (!TronAddress::isValid($wallet)) {
            $this->telegram->sendMessage($chatId, "❌ Invalid wallet address. Please enter a valid TRX wallet address.", ['reply_markup' => $backKeyboard]);
            return;
        }

        $sd     = $wState->data ?? [];
        $amount = (float) ($sd['amount'] ?? 0);

        if (!$amount) {
            $this->clearUserState((string) $user->telegram_id);
            $this->telegram->sendMessage($chatId, "❌ Session expired. Please start the withdrawal again.");
            $this->showMainMenu($chatId);
            return;
        }

        $this->clearUserState((string) $user->telegram_id);

        try {
            $withdrawal = $this->withdrawalService->createWithdrawalRequest($user, $amount, $wallet);
            SendWithdrawalAdminNotificationJob::dispatch($withdrawal->id);
            if ($user->isPremium()) ProcessWithdrawalJob::dispatch($withdrawal->id, 'premium_auto', (string) $user->telegram_id, (string) $chatId);

            $netAmount = number_format((float) $withdrawal->amount - (float) $withdrawal->fee, 8);

            $this->telegram->sendMessage(
                $chatId,
                "⏳ <b>Withdrawal Pending</b>\n\n" .
                "Your withdrawal request has been received and is now being processed.\n\n" .
                "💰 <b>Amount:</b> {$netAmount} TRX\n" .
                "🏦 <b>Wallet:</b> <code>{$withdrawal->wallet_address}</code>\n" .
                "🧾 <b>Reference:</b> {$withdrawal->reference}\n\n" .
                "Most withdrawals are processed within <b>15–30 minutes</b>. In some cases, it may take up to <b>12 hours</b>.\n\n" .
                "You will be notified once your withdrawal is completed."
            );
            $this->showMainMenu($chatId);

        } catch (\Throwable $e) {
            Log::error('Withdrawal request creation failed', ['error' => $e->getMessage(), 'user_id' => $user->id]);
            $this->telegram->sendMessage($chatId, $this->withdrawalCreationErrorMessage($e), ['reply_markup' => $backKeyboard]);
            $this->showMainMenu($chatId);
        }
    }

    private function withdrawalCreationErrorMessage(\Throwable $error): string
    {
        $message = $error->getMessage();
        $known = [
            'Your withdrawal wallet cannot be the Grapes Finance treasury address.' => "❌ <b>Withdrawal Wallet Must Be Changed</b>\n\nYour saved wallet is the Grapes Finance treasury address. Please set a different personal TRX wallet and try again.",
            'Invalid TRON wallet address.' => "❌ <b>Invalid TRX Wallet</b>\n\nPlease save a valid TRON wallet address and try again.",
            'Withdrawal eligibility changed.' => "❌ <b>Withdrawal Details Changed</b>\n\nYour balance or withdrawal limit changed while the request was being created. Open Withdrawal again to see the current amount available.",
            'Withdrawal must be greater than the configured fee.' => "❌ <b>Withdrawal Amount Too Small</b>\n\nThe withdrawal must be greater than the configured fee.",
            'Amount exceeds the current locked balance or withdrawal limit.' => "❌ <b>Withdrawal Amount Unavailable</b>\n\nThe amount is above your current balance or withdrawal limit. Open Withdrawal again to see the updated limit.",
            'TRX amount must have at most 6 decimal places.' => "❌ <b>Invalid Withdrawal Amount</b>\n\nTRX supports a maximum of <b>6 decimal places</b>.",
        ];

        foreach ($known as $prefix => $response) {
            if (str_starts_with($message, $prefix)) return $response;
        }

        return "❌ <b>Withdrawal Request Failed</b>\n\nThe request could not be created. No new withdrawal was recorded and no balance was deducted. Please try again later.";
    }

    // ── Admin: approve withdrawal callback ───────────────────────────────

    private function handleAdminProcessWithdrawal(string $fromTgId, int $chatId, ?int $messageId, string $callbackId, string $data): void
    {
        $adminId = config('treasury.telegram_admin_id');

        if ($fromTgId !== $adminId || (string) $chatId !== $adminId) {
            $this->telegram->answerCallbackQuery($callbackId, '⛔ Access denied.');
            return;
        }

        $withdrawalId = (int) substr($data, strlen('admin_process_withdrawal:'));
        $withdrawal   = Withdrawal::find($withdrawalId);

        if (!$withdrawal) {
            $this->telegram->answerCallbackQuery($callbackId, 'Withdrawal not found.', true);
            return;
        }

        if ($withdrawal->status !== 'pending') {
            $this->telegram->answerCallbackQuery($callbackId, '⚠️ This withdrawal has already been processed.', true);
            return;
        }

        try {
            $this->createWithdrawalAdminChallenge($fromTgId, $chatId, $messageId, 'single', $withdrawal->id);
            $this->telegram->answerCallbackQuery($callbackId, 'Password required.');
        } catch (\RuntimeException $e) {
            $this->telegram->answerCallbackQuery($callbackId, '❌ ' . $e->getMessage(), true);
        }
    }

    // ── Admin: reject withdrawal callback ────────────────────────────────

    private function handleAdminRejectWithdrawal(string $fromTgId, int $chatId, string $callbackId, string $data): void
    {
        $adminId = config('treasury.telegram_admin_id');

        if ($fromTgId !== $adminId || (string) $chatId !== $adminId) {
            $this->telegram->answerCallbackQuery($callbackId, '⛔ Access denied.');
            return;
        }

        $withdrawalId = (int) substr($data, strlen('admin_reject_withdrawal:'));
        $withdrawal   = Withdrawal::find($withdrawalId);

        if (!$withdrawal) {
            $this->telegram->answerCallbackQuery($callbackId, 'Withdrawal not found.', true);
            return;
        }

        if ($withdrawal->status !== 'pending') {
            $this->telegram->answerCallbackQuery($callbackId, '⚠️ This withdrawal has already been processed.', true);
            return;
        }

        try {
            $this->withdrawalService->rejectWithdrawal($withdrawal, $fromTgId);
            $this->telegram->answerCallbackQuery($callbackId, '❌ Withdrawal rejected.');
        } catch (\RuntimeException $e) {
            $this->telegram->answerCallbackQuery($callbackId, '❌ ' . $e->getMessage(), true);
        }
    }

    private function showWithdrawalAdminMenu(int $chatId): void
    {
        $this->telegram->sendMessage($chatId, "🏦 <b>Withdrawal Administration</b>", ['reply_markup'=>['inline_keyboard'=>[[['text'=>'Summary','callback_data'=>'withdrawal_admin_summary'],['text'=>'Process Pending','callback_data'=>'withdrawal_admin_process_all']]]]]);
    }

    private function handleBoost(User $user, int $chatId, int $page = 0): void
    {
        $query = Investment::where('user_id', $user->id)
            ->where('status', 'pending')
            ->where('due_at', '>', now())
            ->orderBy('due_at');
        $total = (clone $query)->count();
        $lastPage = max(0, (int) ceil($total / 5) - 1);
        $page = max(0, min($page, $lastPage));
        $investments = $query->skip($page * 5)->take(5)->get();
        cache()->put("boost_page_{$chatId}", $page, now()->addMinutes(30));
        cache()->put("pagination_context_{$chatId}", 'boost', now()->addMinutes(30));

        $text = "🚀 <b>Boost the speed of your investments returns!</b>\n"
            . "Invite a friend now and <u>slice your wait time for investment returns right down with every referral that joins!</u> Rally your friends to join in and watch how quickly you all move forward.";

        if ($investments->isEmpty()) {
            $text .= "\n\n✨ <b>No active investments found</b>";
        } else {
            $username = ltrim((string) config('telegram.bot_username'), '@');
            foreach ($investments as $investment) {
                $amount = rtrim(rtrim(number_format((float) $investment->amount, 8, '.', ''), '0'), '.');
                $boosted = InvestmentBoostReferral::where('investment_id', $investment->id)->where('status', 'applied')->count();
                $remaining = max(1, $investment->due_at->getTimestamp() - now()->getTimestamp());
                $link = "https://t.me/{$username}?start=c{$user->telegram_id}_{$investment->id}";
                $text .= "\n\n🆔 <b>#{$investment->id}</b> <i>(Boosted: {$boosted} times)</i>"
                    . "\n♻️ Re-Investment of <b>{$amount} TRX</b>"
                    . "\n⏱ " . $this->formatBoostRemaining($remaining) . " until next payment check"
                    . "\n🚀 <b>Boost Link:</b> {$link}";
            }
        }

        $navigation = [];
        if ($page > 0) $navigation[] = ['text' => '⬅️ Previous'];
        if ($page < $lastPage) $navigation[] = ['text' => 'Next ➡️'];
        $rows = $navigation ? [$navigation] : [];
        $rows[] = [['text' => 'Back 🍇']];
        $this->telegram->sendMessage($chatId, $text, ['reply_markup' => [
            'keyboard' => $rows,
            'resize_keyboard' => true,
            'one_time_keyboard' => false,
        ]]);
    }

    private function formatBoostRemaining(int $seconds): string
    {
        $seconds = max(1, $seconds);
        if ($seconds >= 3600) {
            $hours = intdiv($seconds, 3600);
            $minutes = intdiv($seconds % 3600, 60);
            return $minutes > 0
                ? "{$hours} " . ($hours === 1 ? 'hour' : 'hours') . ", {$minutes} " . ($minutes === 1 ? 'minute' : 'minutes')
                : "{$hours} " . ($hours === 1 ? 'hour' : 'hours');
        }
        $minutes = max(1, intdiv($seconds, 60));
        return "{$minutes} " . ($minutes === 1 ? 'minute' : 'minutes');
    }

    private function isTreasuryAdmin(User $user, int $chatId): bool
    {
        $adminId = (string) $this->settings->get(
            'withdrawal_admin_telegram_id',
            config('treasury.telegram_admin_id', '')
        );

        return $adminId !== ''
            && (string) $user->telegram_id === $adminId
            && (string) $chatId === $adminId;
    }

    private function handleTreasuryBalance(int $chatId): void
    {
        $snapshot = app(TreasuryService::class)->refresh();
        $balance = \App\Support\TrxAmount::fromSun((int) ($snapshot->balance_sun ?? 0));
        $rate = (float) $this->settings->get('trx_usd_rate', 0);
        $usdtValue = ((int) ($snapshot->balance_sun ?? 0) / 1_000_000) * $rate;
        $address = htmlspecialchars((string) config('treasury.address'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $this->telegram->sendMessage(
            $chatId,
            "🏦 <b>TRX Balance</b>\n\n" .
            "<b>Balance:</b> {$balance} TRX\n" .
            "<b>Value:</b> " . number_format($usdtValue, 2, '.', ',') . " USDT\n" .
            "<b>Rate:</b> 1 TRX = " . rtrim(rtrim(number_format($rate, 8, '.', ''), '0'), '.') . " USDT\n" .
            "<b>Address:</b> <code>{$address}</code>"
        );
    }

    private function buildExhaustedWithdrawalLimitMessage(array $data, array $cfg): string
    {
        $totalLimit       = number_format((float) $data['total_withdrawal_limit'], 2);
        $totalWithdrawn   = number_format((float) $data['total_withdrawn'], 2);
        $remainingLimit   = number_format((float) $data['remaining_withdrawal_limit'], 2);
        $requiredEarnings = number_format((float) $cfg['affiliate_boost_required'], 2);

        return
            "🔒 <b>Withdrawal Limit Exhausted</b>\n\n" .
            "You have used your currently available withdrawal limit.\n\n" .
            "📈 <b>Total withdrawal limit:</b> {$totalLimit} TRX\n" .
            "💸 <b>Limit already used:</b> {$totalWithdrawn} TRX\n" .
            "🌀 <b>Remaining limit:</b> {$remainingLimit} TRX\n\n" .
            "💡 To get more withdrawal limit, make a new deposit using <b>/deposit</b>. " .
            "You can also unlock the affiliate boost by reaching {$requiredEarnings} TRX in affiliate earnings, " .
            "or subscribe using <b>/premium</b>.";
    }

    private function handleWithdrawalAdminCallback(string $fromTgId, int $chatId, ?int $messageId, string $callbackId, string $operation): void
    {
        if ($fromTgId !== config('treasury.telegram_admin_id') || (string)$chatId !== config('treasury.telegram_admin_id')) {$this->telegram->answerCallbackQuery($callbackId,'Access denied.',true);return;}
        $summary=app(TreasuryService::class)->summary();
        $text="🏦 <b>Withdrawal Summary</b>\n\nPending requests: {$summary['pending_count']}\nGross pending: {$summary['pending_gross']} TRX\nAmount to be paid: {$summary['pending_net']} TRX\nTotal fees: {$summary['pending_fees']} TRX\nTreasury balance: ".\App\Support\TrxAmount::fromSun((int)($summary['snapshot']?->balance_sun??0))." TRX\nBalance remaining after payout: ".\App\Support\TrxAmount::fromSun($summary['projected_after_payout_sun'])." TRX";
        if($operation==='withdrawal_admin_summary'){$this->telegram->editMessageText($chatId,(int)$messageId,$text,['reply_markup'=>json_encode(['inline_keyboard'=>[[['text'=>'Summary','callback_data'=>'withdrawal_admin_summary'],['text'=>'Process Pending','callback_data'=>'withdrawal_admin_process_all']]]])]);$this->telegram->answerCallbackQuery($callbackId);return;}
        if($summary['pending_count']<1||$summary['pending_net']<=0){$this->telegram->answerCallbackQuery($callbackId,'No pending withdrawals.',true);return;}
        $this->createWithdrawalAdminChallenge($fromTgId,$chatId,$messageId,'bulk',null);$this->telegram->answerCallbackQuery($callbackId,'Password required.');
    }

    private function createWithdrawalAdminChallenge(string $adminId, int $chatId, ?int $messageId, string $operation, ?int $withdrawalId): void
    {
        BotState::updateOrCreate(['telegram_id'=>$adminId],['user_id'=>User::where('telegram_id',$adminId)->value('id'),'state'=>'awaiting_withdrawal_admin_password','data'=>['operation'=>$operation,'withdrawal_id'=>$withdrawalId,'chat_id'=>$chatId,'message_id'=>$messageId,'attempts'=>0],'expires_at'=>now()->addSeconds(config('treasury.challenge_ttl'))]);
        $this->telegram->sendMessage($chatId,"🔐 <b>Payout authentication required</b>\nReply with the payout password. The reply will be deleted immediately.");
    }

    private function handleWithdrawalAdminPassword(User $user, int $chatId, array $message, BotState $state, string $password): void
    {
        $messageId=(int)($message['message_id']??0);$deleted=$messageId?$this->telegram->deleteMessage($chatId,$messageId):null;$data=$state->data??[];
        if($state->expires_at?->isPast()||(string)($data['chat_id']??'')!==(string)$chatId){$state->delete();$this->telegram->sendMessage($chatId,'Authentication challenge expired.');return;}
        $hash=(string)config('treasury.admin_password_hash');$valid=$hash!==''&&Hash::check($password,$hash);unset($password);
        if(!$valid){$attempts=(int)($data['attempts']??0)+1;if($attempts>=config('treasury.challenge_attempts'))$state->delete();else{$data['attempts']=$attempts;$state->update(['data'=>$data]);}$this->telegram->sendMessage($chatId,'❌ Incorrect payout password.'.(($deleted['ok']??false)?'':' Password-message deletion failed; delete it manually.'));return;}
        $state->delete();if(($data['operation']??'')==='single'){ProcessWithdrawalJob::dispatch((int)$data['withdrawal_id'],'telegram_admin',(string)$user->telegram_id,(string)$chatId);$this->telegram->sendMessage($chatId,'⏳ Withdrawal payout queued.');return;}
        $ids=Withdrawal::where('status','pending')->whereNull('withdrawal_batch_id')->pluck('id');foreach($ids as $id)ProcessWithdrawalJob::dispatch($id,'telegram_admin',(string)$user->telegram_id,(string)$chatId);$this->telegram->sendMessage($chatId,"⏳ Queued {$ids->count()} pending withdrawals. Each processes independently.");
    }

    // ── Withdrawal state helper ───────────────────────────────────────────

    private function clearUserStateAndGoHome(User $user, int $chatId): void
    {
        $this->clearUserState((string) $user->telegram_id);
        $this->showMainMenu($chatId);
    }

    private function setWithdrawalState(User $user, string $state, array $data = []): void
    {
        BotState::updateOrCreate(
            ['telegram_id' => (string) $user->telegram_id],
            [
                'user_id'    => $user->id,
                'state'      => $state,
                'data'       => $data ?: null,
                'expires_at' => now()->addHour(),
            ]
        );
    }

    private function handleMyAccount(User $user, int $chatId): void
    {
        // ── Daily tasks teaser (sent first, matches reference UI) ──────────
        $this->telegram->sendMessage(
            $chatId,
            "📅 <b>10 daily tasks available today!</b>",
            [
                'reply_markup' => [
                    'inline_keyboard' => [[
                        ['text' => '📅 View Daily Tasks', 'callback_data' => 'view_daily_tasks'],
                    ]],
                ],
            ]
        );

        $withdrawable = (float) $user->balance;

        $activeInvestments = Investment::where('user_id', $user->id)
            ->where('status', 'pending')
            ->sum('amount');

        $totalProfit = Transaction::where('user_id', $user->id)
            ->where('type', 'investment_payout')
            ->sum('amount');

        $totalAffiliate = Transaction::where('user_id', $user->id)
            ->where('type', 'referral_commission')
            ->sum('amount');

        $totalWithdrawn = Withdrawal::where('user_id', $user->id)
            ->whereIn('status', ['approved', 'paid'])
            ->sum('amount');

        $statsText =
            ($user->isPremium() ? "⭐ <b>PREMIUM MEMBER</b> 🎖\n\n" : '') .
            "<b>XGRAPE - ALWAYS UP TOKEN</b>\n" .
            "Earn more yield on your xGrape by pairing with Grape and depositing into one of the best sustainable daily yield contracts based off of the Winepress.\n\n" .
            "<b>🍇 Withdrawable Balance:</b>\n" .
            number_format($withdrawable, 8) . " TRX\n\n" .
            "<b>🍇 Active Investments:</b>\n" .
            number_format((float) $activeInvestments, 8) . " TRX\n\n" .
            "<b>🍇 Total Profit:</b>\n" .
            number_format((float) $totalProfit, 8) . " TRX\n\n" .
            "<b>🍇 Total Affiliate Bonus:</b>\n" .
            number_format((float) $totalAffiliate, 8) . " TRX\n\n" .
            "<b>🍇 Total Withdrawn:</b>\n" .
            number_format((float) $totalWithdrawn, 8) . " TRX";

        $subMenu = [
            'keyboard' => [
                [['text' => '⚙️ Set Wallet'], ['text' => '❓ Contact Us'], ['text' => '🍎 Daily Rewards']],
                [['text' => '✅ Status'],      ['text' => '📔 History'],    ['text' => '🤖 Affiliated Bots']],
                [['text' => 'Back 🍇']],
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => false,
            'selective'         => false,
        ];

        $this->telegram->sendMessage($chatId, $statsText, ['reply_markup' => $subMenu]);

        $commandsText =
            "🔗 <b>Quick Commands:</b>\n" .
            "/investment_history - View current and past investments.\n" .
            "/withdrawal_history - View your past withdrawal.\n" .
            "/transaction_history - View last 15 transactions.";

        $inlineKeyboard = [
            'inline_keyboard' => [
                [
                    ['text' => '🧧 Get Red Packets', 'callback_data' => 'get_red_packets'],
                    ['text' => '🤖 Affiliated Bots',  'callback_data' => 'affiliated_bots'],
                ],
                [
                    ['text' => '⚡ Boost',      'callback_data' => 'boost'],
                    ['text' => '🐖 Piggy Bank', 'callback_data' => 'piggy_bank'],
                    ['text' => '🏦 Vault',      'callback_data' => 'vault'],
                ],
                [
                    ['text' => '⭐ Premium Member', 'callback_data' => 'premium_member'],
                ],
            ],
        ];

        $this->telegram->sendMessage($chatId, $commandsText, ['reply_markup' => $inlineKeyboard]);
    }

    // ─── Account sub-menu handlers ────────────────────────────────────────

    private function handleSetWallet(User $user, int $chatId): void
    {
        $wallet = $user->wallet_address;
        $walletDisplay = $wallet
            ? "<code>{$wallet}</code>"
            : "<code>not set</code>";

        $this->telegram->sendMessage(
            $chatId,
            "🔍 <b>Your currently assigned TRX wallet address is</b>\n{$walletDisplay}\n\n" .
            "💰 <b>Please note that this wallet address will be used for all future withdrawals.</b>",
            [
                'reply_markup' => [
                    'inline_keyboard' => [[
                        ['text' => '💼 Set / Change Wallet', 'callback_data' => 'set_wallet_prompt'],
                    ]],
                ],
            ]
        );
    }

    private function handleSetWalletPromptCallback(User $user, int $chatId, int $messageId, string $callbackId): void
    {
        $this->setWithdrawalState($user, 'awaiting_set_wallet');

        $this->telegram->editMessageText(
            $chatId,
            $messageId,
            "📝 <b>Enter your TRX wallet address below and it will be saved for all future withdrawals.</b>\n\n" .
            "If you need a <b>Destination Tag</b>, send it together with the wallet, divided with a space. For example:\n" .
            "<code>YourWalletHere 12345</code>\n\n" .
            "You can still change your wallet address later on."
        );

        $this->telegram->answerCallbackQuery($callbackId);
    }

    private function handleSetWalletInput(User $user, int $chatId, string $text): void
    {
        $input  = trim($text);
        $parts  = explode(' ', $input, 2);
        $wallet = $parts[0];

        if (!$this->isValidTrxWallet($wallet)) {
            $this->telegram->sendMessage(
                $chatId,
                "🖊 <b>Error:</b> This is not a wallet address! Send /start to return to the menu, or send a correct address"
            );
            return;
        }

        if (hash_equals((string) config('treasury.address'), $wallet)) {
            $this->telegram->sendMessage(
                $chatId,
                "❌ <b>This wallet cannot be used for withdrawals.</b>\n\nPlease enter a different personal TRX wallet address."
            );
            return;
        }

        $user->update(['wallet_address' => $wallet]);
        $this->clearUserState((string) $user->telegram_id);

        $this->telegram->sendMessage(
            $chatId,
            "⚠️ <b><u>Important Notice</u></b>\n" .
            "Your wallet has been updated, and your new address is\n" .
            "<b>{$wallet}</b>\n\n" .
            "Please ensure that your wallet address is correct, as we will not be responsible for any withdrawals sent to an incorrect wallet. Additionally, please note that no refunds will be entertained in such cases.",
            [
                'reply_markup' => [
                    'keyboard'        => [[['text' => 'Back 🍇']]],
                    'resize_keyboard' => true,
                ],
            ]
        );
    }

    private function isValidTrxWallet(string $wallet): bool
    {
        return TronAddress::isValid($wallet);
    }

    private function handleContactUs(User $user, int $chatId): void
    {
        $conversation = $this->support()->getOrCreateConversation($user);
        if ($conversation->support_banned) {
            $this->telegram->sendMessage(
                $chatId,
                "🚫 <b>Support Access Restricted</b>\n\nYou have been banned from using the support line. If you believe this is a mistake, please contact us through another channel."
            );
            return;
        }

        $this->clearUserState((string) $user->telegram_id);
        BotState::create([
            'telegram_id' => (string) $user->telegram_id,
            'state'       => 'awaiting_support_message',
        ]);

        $keyboard = [
            'keyboard' => [
                [['text' => '⚙️ Set Wallet'], ['text' => '❓ Contact Us'], ['text' => '🍎 Daily Rewards']],
                [['text' => '✅ Status'], ['text' => '📔 History'], ['text' => '🤖 Affiliated Bots']],
                [['text' => 'Back 🍇']],
            ],
            'resize_keyboard' => true,
        ];

        $this->telegram->sendMessage(
            $chatId,
            "❓ <b>Support Chat</b>\n\n" .
            "Hello! 👋 Welcome to our Support Chat. I'm here to help answer your questions and resolve any issues you might be experiencing.\n\n" .
            "Please send your message below, and our support team will reply as soon as possible.\n\n" .
            "<i>/validate to see your validation token.</i>",
            ['reply_markup' => $keyboard]
        );
    }

    private function handleStatus(User $user, int $chatId): void
    {
        $mode            = $this->settings->get('stats_mode', 'real');
        $rate            = (float) $this->settings->get('trx_usd_rate', '0');
        $manualUsers     = (int) $this->settings->get('stats_manual_users', '0');
        $manualDeposited = (float) $this->settings->get('stats_manual_deposited', '0');
        $manualWithdrawn = (float) $this->settings->get('stats_manual_withdrawn', '0');

        if ($mode === 'manual') {
            $totalUsers     = $manualUsers;
            $totalDeposited = $manualDeposited;
            $totalWithdrawn = $manualWithdrawn;
        } elseif ($mode === 'combined') {
            $totalUsers     = User::count() + $manualUsers;
            $totalDeposited = (float) \App\Models\Deposit::where('status', 'success')->sum('amount') + $manualDeposited;
            $totalWithdrawn = (float) Withdrawal::where('status', 'approved')->sum('amount') + $manualWithdrawn;
        } else {
            $totalUsers     = User::count();
            $totalDeposited = (float) \App\Models\Deposit::where('status', 'success')->sum('amount');
            $totalWithdrawn = (float) Withdrawal::where('status', 'approved')->sum('amount');
        }

        $depositedUsd = $rate > 0 ? '$' . number_format($totalDeposited * $rate, 2) : '$—';
        $withdrawnUsd = $rate > 0 ? '$' . number_format($totalWithdrawn * $rate, 2) : '$—';

        $text  = "<b>Account Information</b>\n\n";
        $text .= "🍇 <b>Total Users:</b>\n";
        $text .= number_format($totalUsers) . " Grapes Finance Users\n\n";
        $text .= "🍇 <b>Total Liquidity Deposited:</b>\n";
        $text .= number_format($totalDeposited, 8, '.', '') . " TRX\n";
        $text .= "{$depositedUsd} USD\n\n";
        $text .= "🍇 <b>Total Liquidity Withdrawn:</b>\n";
        $text .= number_format($totalWithdrawn, 8, '.', '') . " TRX\n";
        $text .= "{$withdrawnUsd} USD";

        $this->telegram->sendMessage($chatId, $text);
    }

    private function handleHistory(User $user, int $chatId): void
    {
        $this->telegram->sendMessage(
            $chatId,
            "🧧 <b>Have you claimed your daily Red Packet?</b>\n" .
            "<i>Send /getredpackets to view them now.</i>"
        );

        $this->handleInvestmentHistory($user, $chatId);
        $this->handleWithdrawalHistory($user, $chatId);
        $this->handleTransactionHistory($user, $chatId);
    }

    private function handleAffiliatedBots(int $chatId): void
    {
        $title       = $this->settings->get('affiliated_bots_title', 'Explore Our Affiliated Bots');
        $titleUrl    = $this->settings->get('affiliated_bots_title_url', '');
        $description = $this->settings->get('affiliated_bots_description', 'Join now to start enjoying the perks and rewards from our premium partners!');
        $bots        = json_decode($this->settings->get('affiliated_bots_json', '[]'), true) ?: [];
        $footer      = $this->settings->get('affiliated_bots_footer', '');
        $moreButtons = json_decode($this->settings->get('affiliated_bots_more_buttons_json', '[]'), true) ?: [];

        $titleText = $titleUrl
            ? "⭐ <a href=\"{$titleUrl}\"><b>{$title}</b></a> ⭐"
            : "⭐ <b>{$title}</b> ⭐";

        $text = "{$titleText}\n{$description}";

        if (empty($bots)) {
            $text .= "\n\n<i>No affiliate bots at the moment</i>";
        } else {
            foreach ($bots as $i => $bot) {
                $name     = htmlspecialchars($bot['name'] ?? '', ENT_XML1);
                $username = ltrim($bot['username'] ?? '', '@');
                $url      = !empty($bot['url']) ? $bot['url'] : "https://t.me/{$username}";
                $n        = $i + 1;
                $text    .= "\n\n{$n}) {$name}\n<a href=\"{$url}\">@{$username}</a>";
            }
        }

        if ($footer) {
            $text .= "\n\n{$footer}";
        }

        $extra = ['disable_web_page_preview' => true];

        if (!empty($moreButtons)) {
            $keyboard = [];
            foreach ($moreButtons as $btn) {
                $label = $btn['label'] ?? '';
                $count = isset($btn['count']) && $btn['count'] > 0 ? $btn['count'] : null;
                $url   = $btn['url'] ?? '';
                if ($label && $url) {
                    $btnText    = $count ? "🔄 See more {$label} ({$count} left)" : "🔄 See more {$label}";
                    $keyboard[] = [['text' => $btnText, 'url' => $url]];
                }
            }
            if (!empty($keyboard)) {
                $extra['reply_markup'] = json_encode(['inline_keyboard' => $keyboard]);
            }
        }

        $this->telegram->sendMessage($chatId, $text, $extra);
    }

    private function handleValidate(int $chatId): void
    {
        $token = $this->settings->get('validate_token', '☀️🎸🚗😺');

        $text  = "🚨 <b>SECURITY ALERT:</b> We are aware of unauthorized bots impersonating our service. To ensure your security, please verify the Verification Token provided by our official bots.\n\n";
        $text .= "<b>Verification Token:</b>\n";
        $text .= "{$token}\n\n";
        $text .= "<b>Verification Instructions:</b>\n";
        $text .= "- Verify this code matches the one in other bots claiming to be from us.\n";
        $text .= "- Suspect a bot? Send /validate in any of our bot to get the code again for comparison.\n";
        $text .= "- Keep this code confidential to secure your interactions with us.\n\n";
        $text .= "<b>Need Assistance?</b> Send /supportchat to log a ticket with our support team.\n\n";
        $text .= "Remember, your security is our top priority. Always verify the token to ensure you're interacting with our official bots.";

        $this->telegram->sendMessage($chatId, $text);
    }

    private function handleSupportMessage(User $user, int $chatId, string $text): void
    {
        $conversation = $this->support()->getOrCreateConversation($user);
        if ($conversation->support_banned) {
            $this->clearUserState((string) $user->telegram_id);
            $this->telegram->sendMessage(
                $chatId,
                "🚫 <b>Support Access Restricted</b>\n\nYou have been banned from using the support line. If you believe this is a mistake, please contact us through another channel."
            );
            return;
        }

        // Minimum 15 characters for text messages
        if (mb_strlen($text) < 15) {
            $keyboard = [
                'keyboard'        => [[['text' => 'Back 🍇']]],
                'resize_keyboard' => true,
            ];
            $this->telegram->sendMessage(
                $chatId,
                "⚠️ To help us assist you better, please send a longer message detailing the issue clearly. Include specific examples, what you encountered, and avoid sending greetings like 'Hi'. Also, refrain from submitting multiple support tickets as this may delay our response. Thank you!",
                ['reply_markup' => $keyboard]
            );
            return;
        }

        try {
            $support      = $this->support();
            $conversation = $support->getOrCreateConversation($user);
            $msgRecord    = $support->saveUserMessage($user, $text);
            $support->notifyAdmin($conversation, $msgRecord);
            $this->clearUserState((string) $user->telegram_id);
            $this->telegram->sendMessage($chatId, $support->buildSuccessMessage($text));
        } catch (\Throwable $e) {
            Log::error('Support message handling failed: ' . $e->getMessage());
            $this->telegram->sendMessage($chatId, "❌ Failed to send your message. Please try again.");
        }
    }

    private function handleSupportMediaMessage(User $user, int $chatId, array $message, string $mediaType): void
    {
        $caption       = trim($message['caption'] ?? '');
        $telegramMsgId = (int) ($message['message_id'] ?? 0);

        // Extract Telegram file_id for admin preview
        $fileId = null;
        if (isset($message['photo']) && is_array($message['photo'])) {
            $largest = end($message['photo']);
            $fileId  = $largest['file_id'] ?? null;
        } elseif (isset($message['animation']['file_id'])) {
            $fileId = $message['animation']['file_id'];
        } elseif (isset($message['document']['file_id'])) {
            $fileId = $message['document']['file_id'];
        } elseif (isset($message['video']['file_id'])) {
            $fileId = $message['video']['file_id'];
        } elseif (isset($message['sticker']['file_id'])) {
            $fileId = $message['sticker']['file_id'];
        }

        try {
            $support      = $this->support();
            $conversation = $support->getOrCreateConversation($user);

            if ($conversation->support_banned) {
                $this->clearUserState((string) $user->telegram_id);
                $this->telegram->sendMessage(
                    $chatId,
                    "🚫 <b>Support Access Restricted</b>\n\nYou have been banned from using the support line. If you believe this is a mistake, please contact us through another channel."
                );
                return;
            }

            $msgRecord = $support->saveUserMessage($user, $caption, $telegramMsgId);
            $msgRecord->update(['media_type' => $mediaType, 'file_id' => $fileId]);

            $support->notifyAdmin($conversation, $msgRecord);
            $this->clearUserState((string) $user->telegram_id);
            $this->telegram->sendMessage($chatId, $support->buildSuccessMessage($caption ?: "[{$mediaType}]"));
        } catch (\Throwable $e) {
            Log::error('Support media message failed: ' . $e->getMessage());
            $this->telegram->sendMessage($chatId, "❌ Failed to send your message. Please try again.");
        }
    }

    private function detectMediaType(array $message): ?string
    {
        if (isset($message['photo']))     return 'photo';
        if (isset($message['document']))  return 'document';
        if (isset($message['animation'])) return 'gif';
        if (isset($message['video']))     return 'video';
        if (isset($message['sticker']))   return 'sticker';
        if (isset($message['voice']))     return 'voice';
        if (isset($message['audio']))     return 'audio';
        return null;
    }

    private function handleAdminReplyCommand(User $user, int $chatId, string $text): void
    {
        $adminTgId = $this->settings->get('support_admin_telegram_id', '5951238801');

        if ((string) $user->telegram_id !== $adminTgId) {
            $this->telegram->sendMessage($chatId, "Access denied.");
            return;
        }

        // /reply {telegram_id} {message...}
        $parts = explode(' ', $text, 3);
        if (count($parts) < 3 || empty(trim($parts[2]))) {
            $this->telegram->sendMessage($chatId, "Usage: /reply {telegram_id} your message here");
            return;
        }

        $targetTgId = trim($parts[1]);
        $replyText  = trim($parts[2]);

        try {
            $this->support()->replyFromTelegramAdmin($adminTgId, $targetTgId, $replyText);
        } catch (\Throwable $e) {
            Log::error('Admin /reply command failed: ' . $e->getMessage());
            $this->telegram->sendMessage($chatId, "❌ Error: " . $e->getMessage());
        }
    }

    private function handleSupportMarkReadCallback(User $user, string $callbackId, int $conversationId): void
    {
        $adminTgId = $this->settings->get('support_admin_telegram_id', '5951238801');

        if ((string) $user->telegram_id !== $adminTgId) {
            $this->telegram->answerCallbackQuery($callbackId, 'Access denied.', true);
            return;
        }

        try {
            $conversation = \App\Models\SupportConversation::find($conversationId);
            if ($conversation) {
                $this->support()->markConversationRead($conversation);
            }
        } catch (\Throwable $e) {
            Log::error('support_mark_read callback failed: ' . $e->getMessage());
        }

        $this->telegram->answerCallbackQuery($callbackId, '✅ Marked as read.');
    }

    private function handleSupportViewHistoryCallback(User $user, int $chatId, string $callbackId, int $conversationId): void
    {
        $adminTgId = $this->settings->get('support_admin_telegram_id', '5951238801');

        if ((string) $user->telegram_id !== $adminTgId) {
            $this->telegram->answerCallbackQuery($callbackId, 'Access denied.', true);
            return;
        }

        $this->telegram->answerCallbackQuery($callbackId);

        try {
            $conversation = \App\Models\SupportConversation::with(['messages' => fn($q) => $q->latest()->limit(10)])->find($conversationId);

            if (!$conversation) {
                $this->telegram->sendMessage($chatId, "❌ Conversation not found.");
                return;
            }

            $userName = htmlspecialchars(($conversation->first_name ?? '') . ' @' . ($conversation->username ?? 'no_username'), ENT_XML1);
            $text = "📜 <b>Support History</b>\n👤 {$userName} | <code>{$conversation->telegram_id}</code>\n\n";

            $messages = $conversation->messages->reverse();
            foreach ($messages as $msg) {
                $sender  = $msg->sender_type === 'user' ? '👤' : '🔵 Admin';
                $time    = $msg->created_at->format('m/d H:i');
                $content = htmlspecialchars($msg->message, ENT_XML1);
                $text   .= "{$sender} <i>{$time}</i>\n{$content}\n\n";
            }

            $this->telegram->sendMessage($chatId, $text);
        } catch (\Throwable $e) {
            Log::error('support_view_history callback failed: ' . $e->getMessage());
            $this->telegram->sendMessage($chatId, "❌ Error loading history.");
        }
    }

    private function handleSupportReplyUserCallback(User $user, int $chatId, string $callbackId, int $conversationId, ?int $notificationMsgId): void
    {
        $adminTgId = $this->settings->get('support_admin_telegram_id', '');

        if ((string) $user->telegram_id !== $adminTgId) {
            $this->telegram->answerCallbackQuery($callbackId, '🚫 Access denied.', true);
            return;
        }

        $conversation = \App\Models\SupportConversation::find($conversationId);
        if (!$conversation) {
            $this->telegram->answerCallbackQuery($callbackId, '❌ Conversation not found.', true);
            return;
        }

        $this->telegram->answerCallbackQuery($callbackId);

        $firstName = htmlspecialchars($conversation->first_name ?? 'User', ENT_XML1);

        $response = $this->telegram->sendMessage($chatId, "✍️ <b>Replying to {$firstName}:</b>\nType your message below.", [
            'reply_markup' => ['force_reply' => true, 'selective' => false],
        ]);

        $forceReplyMsgId = $response['result']['message_id'] ?? null;

        $this->clearUserState((string) $user->telegram_id);
        BotState::create([
            'telegram_id' => (string) $user->telegram_id,
            'state'       => 'awaiting_admin_support_reply',
            'data'        => [
                'conversation_id'    => $conversationId,
                'notification_msg_id' => $notificationMsgId,
                'force_reply_msg_id'  => $forceReplyMsgId,
            ],
        ]);
    }

    private function handleSupportReplyAdminCallback(User $user, int $chatId, string $callbackId): void
    {
        $this->telegram->answerCallbackQuery($callbackId);

        $this->clearUserState((string) $user->telegram_id);
        BotState::create([
            'telegram_id' => (string) $user->telegram_id,
            'state'       => 'awaiting_support_message',
        ]);

        $this->telegram->sendMessage(
            $chatId,
            "✍️ Please type your reply below. Our support team will receive it immediately."
        );
    }

    private function handleAdminSupportReplyInput(User $user, int $chatId, string $text, BotState $state): void
    {
        $adminTgId = $this->settings->get('support_admin_telegram_id', '');

        if ((string) $user->telegram_id !== $adminTgId) {
            $this->clearUserState((string) $user->telegram_id);
            return;
        }

        $conversationId    = $state->data['conversation_id'] ?? null;
        $notificationMsgId = $state->data['notification_msg_id'] ?? null;
        $forceReplyMsgId   = $state->data['force_reply_msg_id'] ?? null;

        $this->clearUserState((string) $user->telegram_id);

        if (!$conversationId) {
            $this->telegram->sendMessage($chatId, "❌ Session expired. Please tap [💬 Reply User] again.");
            return;
        }

        $conversation = \App\Models\SupportConversation::find($conversationId);
        if (!$conversation) {
            $this->telegram->sendMessage($chatId, "❌ Conversation not found.");
            return;
        }

        try {
            $success = $this->support()->replyFromAdmin($conversation, $text);

            if ($forceReplyMsgId) {
                $this->telegram->deleteMessage($chatId, (int) $forceReplyMsgId);
            }
            if ($notificationMsgId) {
                $this->telegram->deleteMessage($chatId, (int) $notificationMsgId);
            }

            if ($success) {
                $userName = htmlspecialchars($conversation->first_name ?? 'User', ENT_XML1);
                $this->telegram->sendMessage($chatId, "✅ Reply sent to <b>{$userName}</b>.");
            } else {
                $this->telegram->sendMessage($chatId, "❌ Failed to deliver reply. The user may have blocked the bot.");
            }
        } catch (\Throwable $e) {
            Log::error('Admin support reply failed: ' . $e->getMessage());
            $this->telegram->sendMessage($chatId, "❌ Error sending reply.");
        }
    }

    private function handleAdminSupportMediaReply(User $user, int $chatId, array $message, string $mediaType, BotState $state): void
    {
        $adminTgId = $this->settings->get('support_admin_telegram_id', '');

        if ((string) $user->telegram_id !== $adminTgId) {
            $this->clearUserState((string) $user->telegram_id);
            return;
        }

        $conversationId    = $state->data['conversation_id'] ?? null;
        $notificationMsgId = $state->data['notification_msg_id'] ?? null;
        $forceReplyMsgId   = $state->data['force_reply_msg_id'] ?? null;

        $this->clearUserState((string) $user->telegram_id);

        if (!$conversationId) {
            $this->telegram->sendMessage($chatId, "❌ Session expired. Please tap [💬 Reply User] again.");
            return;
        }

        $conversation = \App\Models\SupportConversation::find($conversationId);
        if (!$conversation) {
            $this->telegram->sendMessage($chatId, "❌ Conversation not found.");
            return;
        }

        // Extract the file_id from the media
        $fileId = null;
        if (isset($message['photo']) && is_array($message['photo'])) {
            $largest = end($message['photo']);
            $fileId  = $largest['file_id'] ?? null;
        } elseif (isset($message['animation']['file_id'])) {
            $fileId = $message['animation']['file_id'];
        } elseif (isset($message['document']['file_id'])) {
            $fileId = $message['document']['file_id'];
        } elseif (isset($message['video']['file_id'])) {
            $fileId = $message['video']['file_id'];
        } elseif (isset($message['sticker']['file_id'])) {
            $fileId = $message['sticker']['file_id'];
        }

        $caption       = trim($message['caption'] ?? '');
        $telegramMsgId = (int) ($message['message_id'] ?? 0);

        try {
            $success = $this->support()->replyFromAdminWithMedia(
                $conversation,
                $caption,
                $mediaType,
                $fileId,
                $telegramMsgId,
                (string) $user->telegram_id
            );

            if ($forceReplyMsgId) {
                $this->telegram->deleteMessage($chatId, (int) $forceReplyMsgId);
            }
            if ($notificationMsgId) {
                $this->telegram->deleteMessage($chatId, (int) $notificationMsgId);
            }

            if ($success) {
                $userName = htmlspecialchars($conversation->first_name ?? 'User', ENT_XML1);
                $this->telegram->sendMessage($chatId, "✅ Media reply sent to <b>{$userName}</b>.");
            } else {
                $this->telegram->sendMessage($chatId, "❌ Failed to deliver media reply. The user may have blocked the bot.");
            }
        } catch (\Throwable $e) {
            Log::error('Admin support media reply failed: ' . $e->getMessage());
            $this->telegram->sendMessage($chatId, "❌ Error sending media reply.");
        }
    }

    private function handleDetailedReferralReport(User $user, int $chatId, ?string $callbackId = null, int $page = 1): void
    {
        if ($callbackId) $this->telegram->answerCallbackQuery($callbackId);

        $query = User::where('referral_parent_id', $user->id)->orderByDesc('created_at');
        $total = (clone $query)->count();
        $perPage = 10;
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $lastPage));
        $referrals = $query->forPage($page, $perPage)->get();

        cache()->put("pagination_context_{$chatId}", 'detailed_referrals', now()->addMinutes(30));
        cache()->put("detailed_referrals_page_{$chatId}", $page, now()->addMinutes(30));

        $navigation = [];
        if ($page > 1) $navigation[] = ['text' => '⬅️ Previous'];
        if ($page < $lastPage) $navigation[] = ['text' => 'Next ➡️'];
        $keyboard = $navigation ? [$navigation] : [];
        $keyboard[] = [['text' => 'Back 🍇']];
        $replyMarkup = ['keyboard' => $keyboard, 'resize_keyboard' => true, 'one_time_keyboard' => false, 'selective' => false];

        if ($referrals->isEmpty()) {
            $this->telegram->sendMessage($chatId, "📑 <b>Advanced Referrals Report</b>\n\nYou have no direct referrals yet.\n\nShare your referral link to start earning!");
            $this->telegram->sendMessage($chatId, "Use the button below to return.", ['reply_markup' => $replyMarkup]);
            return;
        }

        $referredIds = $referrals->pluck('id');
        $depositTotals = Deposit::whereIn('user_id', $referredIds)
            ->where('status', 'success')->selectRaw('user_id, SUM(amount) as total')
            ->groupBy('user_id')->pluck('total', 'user_id');
        $bonusTransactions = Transaction::where('user_id', $user->id)
            ->where('type', 'referral_bonus')->get(['reference', 'amount']);
        $bonusByReferredId = [];
        foreach ($bonusTransactions as $tx) {
            if (preg_match('/^ref_instant_l\d+_(\d+)$/', $tx->reference, $m)) {
                $rid = (int) $m[1];
                $bonusByReferredId[$rid] = ($bonusByReferredId[$rid] ?? 0.0) + (float) $tx->amount;
            }
        }

        $msg = "📑 <b>Advanced Referrals Report</b>\n\n<b>Total Referrals:</b> {$total}\n<b>Page:</b> {$page}/{$lastPage}\n\n";
        foreach ($referrals as $index => $referred) {
            $position = (($page - 1) * $perPage) + $index + 1;
            $deposits = number_format((float) ($depositTotals[$referred->id] ?? 0), 4);
            $bonus = number_format((float) ($bonusByReferredId[$referred->id] ?? 0), 4);
            $lastUsed = $referred->updated_at->diffForHumans();
            $status = $referred->status === 'active' && $referred->channel_joined ? '✅ Active' : '❌ In-active';
            $msg .= "👤 <b>Referral #{$position}</b>\n";
            $msg .= "➕ Deposits: {$deposits} TRX\n➕ Earned Bonus: {$bonus} TRX\n⌚ Last Used: {$lastUsed}\nStatus: {$status}\n\n";
        }

        $this->telegram->sendMessage($chatId, rtrim($msg));
        $this->telegram->sendMessage($chatId, "Page {$page} of {$lastPage}. Use the buttons below to browse referrals or go back.", ['reply_markup' => $replyMarkup]);
    }

    private function handleComingSoonCallback(string $callbackId): void
    {
        $this->telegram->answerCallbackQuery($callbackId, '🚧 Coming Soon!', true);
    }

    // ─── Slash command history handlers ───────────────────────────────────

    private function handleInvestmentHistory(User $user, int $chatId): void
    {
        $active = Investment::where('user_id', $user->id)
            ->where('status', 'pending')
            ->latest()
            ->limit(10)
            ->get();

        $expired = Investment::where('user_id', $user->id)
            ->where('status', 'paid')
            ->latest()
            ->limit(10)
            ->get();

        // — Active investments message —
        $activeText  = "🌟 <b>Last 10 Active Investments</b> 🌟\n\n";
        $activeText .= "<i>Here's a quick look at your current active investments:</i>\n\n";

        if ($active->isEmpty()) {
            $activeText .= "✨ You currently have no investment history.";
        } else {
            $parts = [];
            foreach ($active as $inv) {
                $secondsLeft   = max(0, $inv->due_at->getTimestamp() - now()->getTimestamp());
                $daysRemaining = (int) floor($secondsLeft / 86400);
                $nextPayment   = $this->formatInvestmentTimeLeft($secondsLeft);
                $schedule      = $this->formatPaymentSchedule((int) $inv->duration_hours);
                $amount        = number_format((float) $inv->amount, 8, '.', '');

                $entry  = "🪪 Investment ID: #{$inv->id}\n";
                $entry .= "💳 Investment of {$amount} TRX\n";
                $entry .= "⏰ Days Remaining: {$daysRemaining} " . ($daysRemaining === 1 ? 'day' : 'days') . "\n";
                $entry .= "📅 Next Payment Due In: {$nextPayment}\n";
                $entry .= "🗓️ Payment Schedule: {$schedule}";
                $parts[] = $entry;
            }
            $activeText .= implode("\n\n", $parts);
        }

        $this->telegram->sendMessage($chatId, $activeText);

        // — Expired investments message —
        $expiredText  = "🌟 <b>Last 10 Expired Investments</b> 🌟\n\n";
        $expiredText .= "<i>Summary of your expired investments:</i>\n\n";

        if ($expired->isEmpty()) {
            $expiredText .= "✨ You currently have no investment history.";
        } else {
            $parts = [];
            foreach ($expired as $inv) {
                $paidAt = ($inv->paid_at ?? $inv->updated_at)->format('y/m/d H:i');
                $amount = number_format((float) $inv->amount, 8, '.', '');

                $entry  = "🪪 Investment ID: #{$inv->id}\n";
                $entry .= "📌 Amount Invested: {$amount} TRX\n";
                $entry .= "🗓️ Last Payment Date: {$paidAt}";
                $parts[] = $entry;
            }
            $expiredText .= implode("\n\n", $parts);
        }

        $this->telegram->sendMessage($chatId, $expiredText);
    }

    private function handleWithdrawalHistory(User $user, int $chatId): void
    {
        $withdrawals = Withdrawal::where('user_id', $user->id)
            ->latest()
            ->limit(15)
            ->get();

        $text  = "🗒️ <b>Withdrawals History</b>\n";
        $text .= "<i>Below are details of your last 15 pending or completed withdrawals:</i>\n\n";

        if ($withdrawals->isEmpty()) {
            $text .= "✨ You currently have no withdrawal history.";
        } else {
            $parts = [];
            foreach ($withdrawals as $w) {
                $paymentDate = ($w->approved_at ?? $w->created_at)->format('y/m/d H:i');
                $amount      = number_format((float) $w->amount, 8, '.', '');

                $entry  = "🆔 Withdrawal ID: #{$w->id}\n";
                $entry .= "📌 Amount Withdrawn: {$amount} TRX\n";
                $entry .= "📅 Payment Date: {$paymentDate}";
                $parts[] = $entry;
            }
            $text .= implode("\n\n", $parts);
        }

        $this->telegram->sendMessage($chatId, $text);
    }

    private function formatInvestmentTimeLeft(int $secondsLeft): string
    {
        if ($secondsLeft <= 0)    return 'Due now';
        if ($secondsLeft < 3600) {
            $n = max(1, (int) ceil($secondsLeft / 60));
            return "{$n} " . ($n === 1 ? 'minute' : 'minutes');
        }
        if ($secondsLeft < 86400) {
            $n = max(1, (int) round($secondsLeft / 3600));
            return "{$n} " . ($n === 1 ? 'hour' : 'hours');
        }
        $n = max(1, (int) round($secondsLeft / 86400));
        return "{$n} " . ($n === 1 ? 'day' : 'days');
    }

    private function formatPaymentSchedule(int $durationHours): string
    {
        if ($durationHours === 1)  return 'Every Hour';
        if ($durationHours === 24) return 'Every Day';
        if ($durationHours < 24)   return "Every {$durationHours} Hours";
        $days = (int) round($durationHours / 24);
        return 'Every ' . ($days === 1 ? 'Day' : "{$days} Days");
    }

    private function handleTransactionHistory(User $user, int $chatId): void
    {
        $transactions = Transaction::where('user_id', $user->id)
            ->latest()
            ->limit(15)
            ->get();

        $text  = "📦 <b>Your Recent Transactions</b>\n";
        $text .= "<i>Below are the last 15 transactions associated with your account:</i>\n\n";

        if ($transactions->isEmpty()) {
            $text .= "✨ You currently have no transaction history.";
        } else {
            $parts = [];
            foreach ($transactions as $txn) {
                $amt    = (float) $txn->amount;
                $sign   = $amt >= 0 ? '➕' : '➖';
                $amount = number_format(abs($amt), 8, '.', '');
                $date   = $txn->created_at->format('Y-m-d H:i');
                // Never expose a referred user's identity in user-visible history.
                $reason = in_array($txn->type, ['referral_bonus', 'referral_commission'], true)
                    ? 'Referral bonus'
                    : ($txn->description ?? $txn->type);

                $entry  = "{$sign} {$amount} TRX on {$date}\n";
                $entry .= "<b>Reason:</b> <i>{$reason}</i>";
                $parts[] = $entry;
            }
            $text .= implode("\n\n", $parts);
        }

        $this->telegram->sendMessage($chatId, $text);
    }

    private function handleReferEarn(User $user, int $chatId): void
    {
        $stats       = $this->referralService->getReferralStats($user);
        $link        = $stats['referral_link'];
        $botUsername = config('telegram.bot_username');

        $l1 = $this->settings->get('referral_level_1_percent', '5');
        $l2 = $this->settings->get('referral_level_2_percent', '3');
        $l3 = $this->settings->get('referral_level_3_percent', '2');
        $l4 = $this->settings->get('referral_level_4_percent', '1');
        $l5 = $this->settings->get('referral_level_5_percent', '0.5');

        $b1 = (float) $this->settings->get('referral_instant_bonus_level_1', '0.1');
        $b2 = (float) $this->settings->get('referral_instant_bonus_level_2', '0.01');
        $b3 = (float) $this->settings->get('referral_instant_bonus_level_3', '0.005');
        $b4 = (float) $this->settings->get('referral_instant_bonus_level_4', '0.001');
        $b5 = (float) $this->settings->get('referral_instant_bonus_level_5', '0.001');

        $fmt = fn(float $n): string => rtrim(rtrim(number_format($n, 8), '0'), '.');

        // ── Message 1: Grapes Finance intro with referral sub-menu keyboard ──
        $replyKeyboard = [
            'keyboard' => [
                [['text' => '📅 Daily Referral Contest']],
                [['text' => 'Back 🍇']],
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => false,
        ];

        $msg1  = "<b>🍇 Welcome to Grape Finance</b>\n";
        $msg1 .= "<i>Stake Grape, Wine, or provide liquidity to earn yield. No lock period.</i>\n\n";
        $msg1 .= "<b>An ecosystem of innovative DeFi products providing real yields &amp; real opportunities, for all types of users and portfolios.</b>\n\n";
        $msg1 .= "<b>How Grapes Finance works</b>\n";
        $msg1 .= "The APR depends on the number of newly minted GRAPE last epoch, the price of GRAPE on the market and the TVL of the Winery which in turn is determined by the price of WINE and the number of WINE staked.\n\n";
        $msg1 .= "🍷 Wine Press (12 hours block)\n";
        $msg1 .= "🥤 Soda Press (6 hours block)\n";
        $msg1 .= "🍾 Seigniorage Yields (3 hours block)\n";
        $msg1 .= "🍇 X-Grapes Farm (1 hour block)\n\n";
        $msg1 .= "Learn more about 🍇 Grapes Finance now {$link}!";

        $this->telegram->sendMessage($chatId, $msg1, ['reply_markup' => $replyKeyboard, 'disable_web_page_preview' => true]);

        // ── Message 2: Commission structure ──────────────────────────────────
        $msg2  = "~~~~~~~~~~~~\n";
        $msg2 .= "You can forward the above message to your friends right away! When a deposit is sent, you will receive a portion of it as your share.\n\n";
        $msg2 .= "1° Level: <b>{$l1}%</b>\n";
        $msg2 .= "2° Level: <b>{$l2}%</b>\n";
        $msg2 .= "3° Level: <b>{$l3}%</b>\n";
        $msg2 .= "4° Level: <b>{$l4}%</b>\n";
        $msg2 .= "5° Level: <b>{$l5}%</b>\n\n";
        $msg2 .= "Additionally, you stand to receive a bonus when your friends sign up using the referral link you provide.\n\n";
        $msg2 .= "1° Level: <b>{$fmt($b1)} TRX</b>\n";
        $msg2 .= "2° Level: <b>{$fmt($b2)} TRX</b>\n";
        $msg2 .= "3° Level: <b>{$fmt($b3)} TRX</b>\n";
        $msg2 .= "4° Level: <b>{$fmt($b4)} TRX</b>\n";
        $msg2 .= "5° Level: <b>{$fmt($b5)} TRX</b>\n\n";
        $msg2 .= "When you share your referral link or someone you refer makes a deposit, you earn Promotional Points. Reinvest those points, and the completed investment return is credited to your withdrawable balance. Start earning now right away!\n\n";
        $msg2 .= "<a href=\"{$link}\">Your Referral Link</a>\n";
        $msg2 .= "{$link}";

        $shareText = "🍇 Join Grapes Finance — Earn TRX Daily!\n\n"
            . "I'm earning passive income with Grapes Finance. Use my referral link to sign up and we both earn bonuses!\n\n"
            . "👉 {$link}\n\n"
            . "Investment plans:\n"
            . "🍷 Wine Press (12 hours block)\n"
            . "🥤 Soda Press (6 hours block)\n"
            . "🍾 Seigniorage Yields (3 hours block)\n"
            . "🍇 X-Grapes Farm (1 hour block)\n\n"
            . "Start earning now: https://t.me/{$botUsername}";

        $shareUrl = "https://t.me/share/url?url=" . urlencode($link) . "&text=" . urlencode($shareText);

        $msg2Keyboard = [
            'inline_keyboard' => [
                [
                    ['text' => '➡ Share Referral Message', 'url' => $shareUrl],
                    ['text' => '🧧 Send Red Packets', 'callback_data' => 'ref_red_packets'],
                ],
            ],
        ];

        $this->telegram->sendMessage($chatId, $msg2, ['reply_markup' => $msg2Keyboard, 'disable_web_page_preview' => true]);

        // ── Message 3: Stats + referral link + inline keyboard ───────────────
        $l1c = $stats['level_1_count'];
        $l2c = $stats['level_2_count'];
        $l3c = $stats['level_3_count'];
        $l4c = $stats['level_4_count'];
        $l5c = $stats['level_5_count'];

        $u = fn(int $c): string => $c === 1 ? 'user' : 'users';

        $msg3  = "🔄 <b>Refer &amp; Earn Statistics</b>\n\n";

        // Level 1 always shown
        $msg3 .= "1° Level: <b>{$l1c}</b> {$u($l1c)}\n";
        // Level 2 shown only if level 1 has ≥ 1 referral
        if ($l1c > 0) {
            $msg3 .= "2° Level: <b>{$l2c}</b> {$u($l2c)}\n";
        }
        // Level 3 shown only if level 2 has ≥ 1 referral
        if ($l2c > 0) {
            $msg3 .= "3° Level: <b>{$l3c}</b> {$u($l3c)}\n";
        }
        // Level 4 shown only if level 3 has ≥ 1 referral
        if ($l3c > 0) {
            $msg3 .= "4° Level: <b>{$l4c}</b> {$u($l4c)}\n";
        }
        // Level 5 shown only if level 4 has ≥ 1 referral
        if ($l4c > 0) {
            $msg3 .= "5° Level: <b>{$l5c}</b> {$u($l5c)}\n";
        }

        $msg3 .= "\n🎯 Promotional Points: <b>{$this->formatTrx((float)$user->promotional_points)} TRX</b>\n";
        $msg3 .= "🔄 Refer &amp; Earn Deposits: <b>0.00000000 TRX</b>\n";
        $msg3 .= "♾ Earnings: <b>0.00000000 TRX</b>";

        $inlineKeyboard = [
            'inline_keyboard' => [
                [
                    ['text' => '📚 Detailed Report', 'callback_data' => 'ref_detailed_report'],
                    ['text' => '👩‍🏫 Tutorial',       'callback_data' => 'ref_tutorial'],
                ],
                [
                    ['text' => '🚨 Tips',          'callback_data' => 'ref_tips'],
                    ['text' => '🏆 Daily Ranking', 'callback_data' => 'ref_daily_ranking'],
                ],
                [['text' => '🎫 FREE Lucky Draw', 'callback_data' => 'ref_lucky_draw']],
            ],
        ];

        $this->telegram->sendMessage($chatId, $msg3, [
            'reply_markup'             => $inlineKeyboard,
            'disable_web_page_preview' => true,
        ]);
    }

    // ─── Daily interaction counter ────────────────────────────────────────

    private function handleDailyReferralRankingCallback(int $chatId, string $callbackId): void
    {
        $this->telegram->answerCallbackQuery($callbackId);
        $this->handleDailyReferralRanking($chatId);
    }

    private function handleDailyRankingExplanationCallback(int $chatId, string $callbackId): void
    {
        $this->telegram->answerCallbackQuery($callbackId);
        $this->sendDailyRankingExplanation($chatId);
    }

    private function handleDailyReferralRanking(int $chatId): void
    {
        $ranking = $this->referralService->getDailyRanking();
        $seconds = (int) $ranking['seconds_remaining'];
        $hours   = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        $text  = "🏆 <b>Daily Top 10 Referral Bonus Contest</b>\n";
        $text .= "Time remaining: {$hours} hours {$minutes} mins\n\n";

        if ($ranking['leaders']->isEmpty()) {
            $text .= "------------";
        } else {
            $medals = ['🥇', '🥈', '🥉'];

            foreach ($ranking['leaders'] as $index => $leader) {
                $position = $index + 1;
                $icon = $medals[$index] ?? '🏅';
                $name = $leader->username
                    ? '@' . $leader->username
                    : trim(($leader->first_name ?? '') . ' ' . ($leader->last_name ?? ''));
                $name = $name !== '' ? $name : "Grapes User #{$leader->user_id}";
                $name = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $earnings = rtrim(rtrim(number_format((float) $leader->referral_earnings, 8), '0'), '.');

                $text .= "{$icon} <b>{$position}. {$name}</b> — {$earnings} TRX\n";
            }

            $text .= "\n------------";
        }

        $this->telegram->sendMessage($chatId, $text, [
            'reply_markup' => [
                'inline_keyboard' => [[
                    ['text' => '❓ What is the Daily Ranking', 'callback_data' => 'ref_daily_ranking_explained'],
                ]],
            ],
        ]);

        $this->telegram->sendMessage(
            $chatId,
            "🐷 <b>Check your savings in the Piggy Bank!</b>\n<i>Send /piggybank now.</i>"
        );
    }

    private function sendDailyRankingExplanation(int $chatId): void
    {
        $text =
            "<blockquote><b>The Daily Ranking Explained 🌟</b></blockquote>\n" .
            "The Daily Ranking is an exciting opportunity that rewards our most dedicated users for their referral efforts. Here's a simple breakdown of how it works:\n\n" .
            "<blockquote><b>Timeframe ⏰</b></blockquote>\n" .
            "<u>The contest runs every day, resetting at midnight.</u> This means that every 24 hours, the slate is wiped clean, and users have a new chance to top the leaderboard.\n\n" .
            "<blockquote><b>Goal 🎯</b></blockquote>\n" .
            "The aim is straightforward: get as many referral earnings as possible within the day. The more people you refer, and the more those people earn or spend, the higher your own earnings will be.\n\n" .
            "<blockquote><b>Rewards 🎁</b></blockquote>\n" .
            "At the end of each day, the top 10 users with the highest referral earnings will receive a bonus. This bonus is divided among the winners as follows:\n\n" .
            "- <b>1st Place:</b> 💎 Receives 100% of their referral bonus earned.\n" .
            "- <b>2nd Place:</b> 🥈 Gets 50% of their referral bonus earned.\n" .
            "- <b>3rd Place:</b> 🥉 Secures 20% of their referral bonus earned.\n" .
            "- <b>4th to 10th Places:</b> Each of these positions will get 5% of their referral bonus earned.\n\n" .
            "<blockquote><b>Why Participate? 🚀</b></blockquote>\n" .
            "Beyond the obvious financial incentive, this contest fosters a sense of community and healthy competition. By participating, you not only have the chance to earn more, but you also play an integral role in growing our platform and community.\n\n" .
            "<blockquote><b>How to Get Started? 🚀</b></blockquote>\n" .
            "If you're not already referring users, now is the time to start. Share your referral link, advocate for the platform, and climb the leaderboard!";

        $this->telegram->sendMessage($chatId, $text);
    }

    private function normalizeRankingQuestion(string $text): string
    {
        $normalized = mb_strtolower(trim($text));
        $normalized = preg_replace('/[^\p{L}\p{N}\s]+/u', '', $normalized) ?? $normalized;

        return preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;
    }

    private function trackDailyInteraction(User $user, int $chatId): void
    {
        $cacheKey = 'dmcnt_' . $user->telegram_id . '_' . now()->format('Ymd');

        // Initialise to 0 with a 48-hour TTL on first message of the day
        Cache::add($cacheKey, 0, 48 * 3600);
        $count = (int) Cache::increment($cacheKey);

        // Fire at 25, 50, 75 — max 3 reminders per day
        if ($count <= 75 && $count % 25 === 0) {
            $this->telegram->sendMessage(
                $chatId,
                "<b>🔔 Remember to sign in daily!\nSend /dailyquests to log your daily activity and earn more.</b>"
            );
        }
    }

    // ─── Daily Bonus (🍎 Daily Rewards button) ───────────────────────────

    private function handleDailyBonus(User $user, int $chatId): void
    {
        $enabled = $this->settings->get('daily_bonus_enabled', 'active');
        if ($enabled !== 'active') {
            $this->telegram->sendMessage($chatId, '🚫 Daily bonus is currently unavailable. Check back soon!');
            return;
        }

        $cooldownHours = max(1, (int) $this->settings->get('daily_bonus_cooldown_hours', 24));
        $lastBonus     = $user->last_daily_bonus_at;

        if ($lastBonus && $lastBonus->copy()->addHours($cooldownHours)->isFuture()) {
            // On cooldown — compute time remaining
            $nextAvailable = $lastBonus->copy()->addHours($cooldownHours);
            $diff          = now()->diff($nextAvailable);
            $totalHours    = ($diff->days * 24) + $diff->h;
            $timeLeft      = "{$totalHours} hours {$diff->i} minutes {$diff->s} seconds";
            $claimLine     = "🚫 Your next available bonus is <b>after {$timeLeft}</b>.";
        } else {
            // Can claim — generate random amount and credit
            $min    = max(0.00000001, (float) $this->settings->get('daily_bonus_min_trx', '0.0001'));
            $max    = max($min + 0.00000001, (float) $this->settings->get('daily_bonus_max_trx', '0.3'));
            $amount = $this->generateDailyBonusAmount($min, $max);

            $user->increment('balance', $amount);
            $user->update(['last_daily_bonus_at' => now()]);

            $txService = app(\App\Services\TransactionService::class);
            $txService->createTransaction($user, 'daily_bonus', $amount, 'Daily bonus reward');

            // Track daily check-in quest (once per day, idempotent)
            $today = now()->toDateString();
            $this->quests()->track($user, 'daily_check_in', 1, "checkin_{$user->id}_{$today}");
            // Track lifetime daily bonus counter (rolling quest, persists across days)
            $this->quests()->track($user, 'get_10_times_daily_bonus', 1, "daily_bonus_{$user->id}_{$today}");

            $amtFmt    = number_format($amount, 8, '.', '');
            $claimLine = "✅ You have earned <b>{$amtFmt} TRX</b> from the bonus.";
        }

        // Build the full message
        $sponsorName = trim((string) $this->settings->get('daily_bonus_sponsor_name', ''));
        $refReward   = trim((string) $this->settings->get('daily_bonus_referral_reward_text', '0.1TRX'));
        $botUsername = config('telegram.bot_username', '');
        $refCode     = $user->referral_code ?? (string) $user->telegram_id;
        $refLink     = $botUsername ? "https://t.me/{$botUsername}?start={$refCode}" : '';

        $msg  = $claimLine . "\n";
        $msg .= "~~~~~~~~~~\n";

        if ($sponsorName !== '') {
            $msg .= "\n<blockquote>{$sponsorName}</blockquote>\n";
        }

        $msg .= "\n🤞 <u>VISIT OUR SPONSORS TO KEEP US GOING!</u> 🤞\n";

        if ($refLink !== '') {
            $msg .= "\n‼️ Share your link {$refLink} <i>and receive {$refReward}.</i>";
        }

        $subMenu = [
            'keyboard'        => [
                [['text' => '🔄 Refer & Earn']],
                [['text' => '🧧 Red Packets']],
            ],
            'resize_keyboard' => true,
        ];

        $this->telegram->sendMessage($chatId, $msg, ['reply_markup' => $subMenu]);
    }

    private function generateDailyBonusAmount(float $min, float $max): float
    {
        $raw = $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
        return round($raw, 8);
    }

    private function handleViewDailyTasksCallback(User $user, int $chatId, string $callbackId): void
    {
        $this->telegram->answerCallbackQuery($callbackId);
        $this->handleDailyQuests($user, $chatId);
    }

    private function handleGetRedPacketsCallback(User $user, int $chatId, string $callbackId): void
    {
        $this->telegram->answerCallbackQuery($callbackId);
        $this->handleGetRedPackets($user, $chatId);
    }

    private function handleAffiliatedBotsCallback(int $chatId, string $callbackId): void
    {
        $this->telegram->answerCallbackQuery($callbackId);
        $this->handleAffiliatedBots($chatId);
    }

    // ─── Daily Quests (/dailyquests command) ──────────────────────────────

    private function handleDailyQuests(User $user, int $chatId): void
    {
        $quests   = $this->quests();
        $text     = $quests->buildQuestMessage($user);
        $signedIn = $quests->hasCheckedInToday($user);

        $keyboard = [
            'inline_keyboard' => [
                [['text' => '⭐ Claim Daily Rewards', 'callback_data' => 'dq_claim']],
                [['text' => $signedIn ? '✅ You\'ve Signed In Today' : '👉 Click to Sign In Today',
                  'callback_data' => 'dq_checkin']],
            ],
        ];

        $this->telegram->sendMessage($chatId, $text, ['reply_markup' => $keyboard]);
    }

    private function handleDailyQuestCheckin(User $user, int $chatId, string $callbackId): void
    {
        $quests = $this->quests();

        if ($quests->hasCheckedInToday($user)) {
            $this->telegram->answerCallbackQuery($callbackId, '✅ You\'ve already signed in today!', true);
            return;
        }

        // Mark check-in as done — no payment here, user must click Claim Daily Rewards
        $today = now()->toDateString();
        $quests->track($user, 'daily_check_in', 1, "checkin_{$user->id}_{$today}");

        $this->telegram->answerCallbackQuery($callbackId);

        $this->telegram->sendMessage($chatId, "✅ You have successfully signed in! Click <b>Claim Daily Rewards</b> to collect your rewards.");

        // Refresh quest view with updated button (no payout, just updated progress)
        $text = $quests->buildQuestMessage($user);
        $keyboard = [
            'inline_keyboard' => [
                [['text' => '⭐ Claim Daily Rewards', 'callback_data' => 'dq_claim']],
                [['text' => '✅ You\'ve Signed In Today', 'callback_data' => 'dq_checkin']],
            ],
        ];
        $this->telegram->sendMessage($chatId, $text, ['reply_markup' => $keyboard]);
    }

    private function handleDailyQuestClaim(User $user, int $chatId, string $callbackId): void
    {
        $this->telegram->answerCallbackQuery($callbackId);

        $transactionService = app(\App\Services\TransactionService::class);
        $result = $this->quests()->claimCompleted($user, $transactionService);

        if ($result['count'] === 0) {
            $this->telegram->sendMessage(
                $chatId,
                "You have either not completed any tasks yet, or all rewards for today have already been claimed."
            );
            return;
        }

        $total = number_format($result['total_trx'], 2);
        $this->telegram->sendMessage(
            $chatId,
            "You have successfully claimed {$total} TRX for completing your daily quests."
        );
    }

    // ─── Default message content ──────────────────────────────────────────

    private function defaultAdminMessage(): string
    {
        return "[ 👨‍💼 Admin Msg:]\n\n" .
            "~~~~~~~~~~\n" .
            "<blockquote>Referral Program</blockquote>\n" .
            "Did you know that you can actually earn passive income simply by sharing your referral links to people? There are 2 ways to earn from sharing your referral link:\n\n" .
            "<blockquote>Referral Bonus</blockquote>\n" .
            "You will receive TRX when you share your link to your friends, on Facebook, Twitter, or any groups and channels. For each successful click on your link, you will <b>receive 0.1TRX</b> immediately.\n\n" .
            "<blockquote>Deposit Bonus</blockquote>\n" .
            "When any of your referrals make a new deposit, you will also <b>receive 20%</b> of their deposits as rewards!\n\n" .
            "<b>Your Unique Referral Link:</b>\n" .
            "👉 {referral_link}\n" .
            "Simple send /tips to see how you can start earning passive income!\n\n" .
            "~~~~~~~~~~";
    }

    private function defaultFeaturedContent(): string
    {
        return "<blockquote>🌍🌍🌍 FEATURED CONTENT 🌍🌍🌍</blockquote>\n" .
            "<b>🍇 Welcome to Grape Finance</b>\n" .
            "Stake Grape, Wine, or provide liquidity to earn yield. No lock period.\n\n" .
            "<b>An ecosystem of innovative DeFi products providing real yields &amp; real opportunities, for all types of users and portfolios.</b>\n\n" .
            "How Grapes Finance works\n" .
            "The APR depends on the number of newly minted GRAPE last epoch, the price of GRAPE on the market and the TVL of the Winery which in turn is determined by the price of WINE and the number of WINE staked.\n\n" .
            "🍷 Wine Press (12 hours block)\n" .
            "🥤 Soda Press (6 hours block)\n" .
            "🍾 Seigniorage Yields (3 hours block)\n" .
            "🍇 X-Grapes Farm (1 hour block)\n\n" .
            "Learn more about 🍇 Grapes Finance now!\n\n\n" .
            "~~~~~~~~~~ 📌 ~~~~~~~~~~\n" .
            "<blockquote>  ✅ JOIN HERE:\n" .
            "@GrapesFinance_premium_v3bot\n" .
            "@GrapesFinance_premium_v3bot\n" .
            "@GrapesFinance_premium_v3bot</blockquote>";
    }

    private function defaultWelcomeMessage(): string
    {
        return "🍇Welcome to Grape Finance\n" .
            "Stake Grape, Wine, or provide liquidity to earn yield. No lock period.\n\n" .
            "An ecosystem of innovative DeFi products providing real yields & real opportunities, for all types of users and portfolios.\n\n" .
            "  How Grapes Finance works\n" .
            "The APR depends on the number of newly minted GRAPE last epoch, the price of GRAPE on the market and the TVL of the Winery which in turn is determined by the price of WINE and the number of WINE staked.\n\n" .
            "  🍷 Wine Press (12 hours block)\n" .
            "🥤 Soda Press (6 hours block)\n" .
            "🍾 Seigniorage Yields (3 hours block)\n" .
            "🍇 X-Grapes Farm (1 hour block)\n\n" .
            "Press /tips to learn more about our investment tips.";
    }

    // ─── Helpers ──────────────────────────────────────────────────────────

    private function isNumeric(string $text): bool
    {
        return is_numeric(trim($text)) && (float) trim($text) > 0;
    }

    // ─── Send Red Packets ─────────────────────────────────────────────────

    private function handleSendRedPackets(User $user, int $chatId): void
    {
        $balance = number_format((float) $user->balance, 8, '.', '');

        BotState::updateOrCreate(
            ['telegram_id' => (string) $user->telegram_id],
            ['state' => 'awaiting_send_red_packets_amount']
        );

        $keyboard = [
            'keyboard' => [
                [['text' => '20'], ['text' => '40'], ['text' => '80']],
                [['text' => 'Back 🍇']],
            ],
            'resize_keyboard'   => true,
            'one_time_keyboard' => false,
        ];

        $this->telegram->sendMessage(
            $chatId,
            "🧧 <b>Sending Red Packets</b> 🧧\n\n" .
            "Dive into the excitement of sharing with Red Packets! Each packet will be randomly filled with an amount from the total you choose to distribute.\n\n" .
            "<b>Your Available Balance:</b> {$balance} 💰\n\n" .
            "When someone receives and opens your Red Packet, they'll join the bot as your referral/downline. It's a fun and engaging way to expand your influence and network.\n\n" .
            "Please specify the total amount you'd like to distribute. Send between:\n" .
            "🧧 <b>20 - 30 TRX</b> for 2 red packets\n" .
            "🧧 <b>40 - 70 TRX</b> for 5 red packets\n" .
            "🧧 <b>80 - 100 TRX</b> for 10 red packets\n\n" .
            "The TRX will be randomly divided amongst the packets, making each one a delightful surprise for the recipient!\n\n" .
            "Why wait? Type the total amount now and start sending joy—and watch your referral network flourish! 💌 Happy sharing!\n\n" .
            "Send /getredpackets to claim Red Packets from other users!",
            ['reply_markup' => $keyboard]
        );
    }

    private function handleSendRedPacketsAmountInput(User $user, int $chatId, string $text): void
    {
        if (! is_numeric($text) || (float) $text <= 0) {
            $this->telegram->sendMessage($chatId, "❌ Please enter an amount between 20 and 100 TRX only.");
            return;
        }

        $amount = (float) $text;
        $tier   = $this->detectRedPacketTier($amount);

        if ($tier === null) {
            $this->telegram->sendMessage($chatId, "❌ Please enter an amount between 20 and 100 TRX only.");
            return;
        }

        if ((float) $user->balance < $amount) {
            $this->telegram->sendMessage($chatId, "❌ You need to have at least {$amount} TRX to send red packets.");
            return;
        }

        $count  = $tier['count'];
        $shares = $this->splitRandomly($amount, $count);

        $fromName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
        if (empty($fromName)) {
            $fromName = $user->username ?? 'Anonymous';
        }

        $botUsername = config('telegram.bot_username', '');

        // Pre-generate unique tokens so claim URLs are known before the transaction
        $tokens = [];
        for ($i = 0; $i < $count; $i++) {
            $tokens[] = strtoupper(Str::random(12));
        }

        $createdPackets = [];
        $batch          = null;
        $batchReference = 'redpacket_create_' . $user->id . '_' . time();

        DB::transaction(function () use ($user, $amount, $count, $shares, $fromName, $botUsername, $tokens, $batchReference, &$createdPackets, &$batch) {
            $user->decrement('balance', $amount);

            app(\App\Services\TransactionService::class)->createTransaction(
                $user,
                'red_packet_send',
                -$amount,
                "Sent {$count} red packet(s)",
                $batchReference
            );

            // Create batch record for tracking
            $batch = RedPacketBatch::create([
                'sender_user_id'     => $user->id,
                'sender_telegram_id' => (string) $user->telegram_id,
                'total_amount'       => $amount,
                'packet_count'       => $count,
                'claimed_count'      => 0,
                'status'             => 'active',
                'reference'          => $batchReference,
            ]);

            foreach ($shares as $i => $share) {
                $token    = $tokens[$i];
                $claimUrl = "https://t.me/{$botUsername}?start=rp_{$token}";

                $createdPackets[] = RedPacket::create([
                    'batch_id'             => $batch->id,
                    'from_name'            => $fromName,
                    'display_balance'      => $share,
                    'display_currency'     => 'TRX',
                    'total_count'          => 1,
                    'remaining_count'      => 1,
                    'claim_url'            => $claimUrl,
                    'claim_token'          => $token,
                    'reward_trx'           => $share,
                    'remaining_amount_trx' => $share,
                    'expires_at'           => now()->addHours(24),
                    'status'               => 'active',
                    'created_by_user_id'   => $user->id,
                    'sender_telegram_id'   => (string) $user->telegram_id,
                ]);
            }
        });

        $this->clearUserState((string) $user->telegram_id);

        // Track creation activity and quest
        if ($batch) {
            $this->redPackets()->trackRedPacketCreation($user, $batch);
        }

        // One send per user per day (idempotent reference prevents double-count)
        $this->quests()->track($user, 'send_red_packets_1_time', 1, 'rp_send_' . $user->id . '_' . now()->toDateString());

        $formattedAmount = number_format($amount, 8, '.', '');
        $this->telegram->sendMessage(
            $chatId,
            "🧧 <b>Red Packets Created!</b>\n\n" .
            "You've successfully created <b>{$count} red packet(s)</b> for <b>{$formattedAmount} TRX</b>!\n\n" .
            "Share each link below with a friend to gift them TRX. Every link can only be claimed once!"
        );

        foreach ($createdPackets as $index => $packet) {
            $num      = $index + 1;
            $claimUrl = $packet->claim_url;
            $shareMsg = rawurlencode("🧧 I've sent you a Red Packet! Tap to open your TRX gift 🎁");
            $shareUrl = 'https://t.me/share/url?url=' . rawurlencode($claimUrl) . '&text=' . $shareMsg;

            $keyboard = ['inline_keyboard' => [[
                ['text' => '📤 Share with a Friend', 'url' => $shareUrl],
            ]]];

            $this->telegram->sendMessage(
                $chatId,
                "🧧 <b>Red Packet {$num} of {$count}</b>\n\n" .
                "⏰ Expires in 24 hours\n\n" .
                "<code>{$claimUrl}</code>",
                ['reply_markup' => $keyboard]
            );
        }

        $this->showMainMenu($chatId);
    }

    private function detectRedPacketTier(float $amount): ?array
    {
        if ($amount >= 20 && $amount <= 30) return ['count' => 2];
        if ($amount >= 40 && $amount <= 70) return ['count' => 5];
        if ($amount >= 80 && $amount <= 100) return ['count' => 10];
        return null;
    }

    private function splitRandomly(float $total, int $count): array
    {
        // Generate N-1 random cut points between 0 and total
        $cuts = [];
        for ($i = 0; $i < $count - 1; $i++) {
            $cuts[] = mt_rand(1, (int) ($total * 1e6) - 1) / 1e6;
        }
        sort($cuts);
        array_unshift($cuts, 0.0);
        $cuts[] = $total;

        $shares = [];
        for ($i = 0; $i < $count; $i++) {
            $shares[] = round($cuts[$i + 1] - $cuts[$i], 8);
        }

        // Fix rounding drift on the last share
        $diff = round($total - array_sum($shares), 8);
        $shares[$count - 1] = round($shares[$count - 1] + $diff, 8);

        return $shares;
    }

    // ─── Red Packets ──────────────────────────────────────────────────────

    private function handleGetRedPackets(User $user, int $chatId): void
    {
        $backKeyboard = [
            'keyboard'        => [[['text' => 'Back 🍇']]],
            'resize_keyboard' => true,
        ];

        // Fetch unclaimed admin tasks in one query instead of one query per task.
        $adminTasks = $this->redPackets()->getActiveAdminTasksForUser($user);

        // Active community packets
        $packets = RedPacket::where('status', 'active')
            ->whereNull('claim_token')
            ->where('remaining_count', '>', 0)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->whereDoesntHave('claims', function ($query) use ($user): void {
                $query->where('user_id', $user->id);
            })
            ->orderBy('expires_at')
            ->get();

        // Total available = all unclaimed admin tasks + unclaimed community packets
        $totalAvailable = $adminTasks->count() + $packets->count();

        $header = "🧧 <b>Red Packets</b>\n\n"
            . "Claim Red Packets from the reward pool! Each user can claim once and receives a random portion. Start your journey with this unique perk!\n\n";

        $footer = "🕐 <i>Active tasks available: {$totalAvailable}</i>\n\n"
            . "Send /sendredpackets to create your own red packets.";

        // Nothing available for this user
        if ($adminTasks->isEmpty() && $packets->isEmpty()) {
            $this->telegram->sendMessage(
                $chatId,
                $header . "✨ No red packets available at the moment.\n\n" . $footer,
                ['disable_web_page_preview' => true, 'reply_markup' => $backKeyboard]
            );
            return;
        }

        $body = '';

        // ── ALL active admin tasks (user hasn't claimed any of these) ─────
        foreach ($adminTasks as $adminTask) {
            $pool  = number_format($adminTask->display_balance, 2);
            $title = $adminTask->title ? htmlspecialchars($adminTask->title, ENT_XML1) : 'Admin Reward Pool';

            $body .= "🎁 <b>{$title}</b>\n";
            $body .= "<b>Total Reward Pool:</b> " . number_format((float)$adminTask->total_trx_reward_pool, 2) . " TRX\n";
            $body .= "<b>Available Balance:</b> <tg-spoiler>{$pool} TRX</tg-spoiler>\n";
            $body .= "<b>Claims:</b> {$adminTask->claimed_count} / {$adminTask->total_claims} (remaining: {$adminTask->remaining_claims})\n";

            if ($adminTask->claim_link_url) {
                // 5-second countdown tracking URL — credit happens after countdown
                $trackingUrl = URL::signedRoute('track.art.claim', ['task' => $adminTask->id, 'user' => $user->id]);
                $body .= "<b><a href=\"{$trackingUrl}\">🎁 Click here to claim your reward!</a></b>\n\n";
            } else {
                $claimLink = $adminTask->claimLink();
                if ($claimLink) {
                    $body .= "<a href=\"{$claimLink}\">🎁 Claim Admin Red Packet</a>\n\n";
                }
            }
        }

        // ── Community packets (already-claimed ones already filtered out) ──
        foreach ($packets as $packet) {
            $displayId = $packet->displayId();
            $hours     = $packet->hoursLeft();
            $timeLeft  = $hours >= 1 ? "{$hours} hr" : '< 1 hr';
            $balance   = number_format((float) $packet->remaining_amount_trx, 2);
            $currency  = htmlspecialchars($packet->display_currency, ENT_XML1);
            $fromName  = htmlspecialchars($packet->from_name, ENT_XML1);

            $body .= "<u>Community Packet #{$displayId} (Time Left: {$timeLeft})</u>\n";
            $body .= "<b>From:</b> {$fromName}\n";
            $body .= "<b>Balance:</b> <tg-spoiler>{$balance} {$currency}</tg-spoiler>\n";
            $body .= "<b>Remaining:</b> {$packet->remaining_count}\n";
            $body .= "<a href=\"{$packet->claim_url}\">🧧 Claim Red Packet</a>\n\n";
        }

        $this->telegram->sendMessage(
            $chatId,
            $header . $body . $footer,
            ['disable_web_page_preview' => true, 'reply_markup' => $backKeyboard]
        );
    }

    /**
     * Lucky-money (hongbao) random distribution.
     * Each call gets a random slice of the remaining pool.
     * Last claimant gets whatever is left so the total is exact.
     */
    private function calculateLuckyAmount(float $remainingPool, int $remainingSlots): float
    {
        if ($remainingSlots <= 1 || $remainingPool <= 0) {
            return round(max($remainingPool, 0), 8);
        }

        $minPerSlot = 0.00000001;

        // Must leave at least $minPerSlot for each remaining user after this one
        $maxAllowed = $remainingPool - ($minPerSlot * ($remainingSlots - 1));

        if ($maxAllowed <= $minPerSlot) {
            return round($minPerSlot, 8);
        }

        // Double-average method: random between min and 2× average of remaining
        $avg       = $remainingPool / $remainingSlots;
        $maxAmount = min($avg * 2, $maxAllowed);

        $amount = $minPerSlot + (($maxAmount - $minPerSlot) * mt_rand() / mt_getrandmax());

        return round(max($minPerSlot, min($amount, $maxAllowed)), 8);
    }

    /**
     * Process a red-packet claim when user arrives via the bot deep link
     * (https://t.me/bot?start=claim_rp_{id}).
     */
    private function handleClaimRedPacketByDeepLink(User $user, int $chatId, int $packetId): void
    {
        // Quick pre-check (no lock needed yet)
        $alreadyClaimed = RedPacketClaim::where('red_packet_id', $packetId)
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyClaimed) {
            $this->telegram->sendMessage($chatId, '✅ You have already claimed this red packet.');
            $this->handleStart($user, $chatId);
            return;
        }

        $claimAmount = null;
        $packet      = null;
        $claimRecord = null;

        try {
            DB::transaction(function () use ($packetId, $user, &$claimAmount, &$packet, &$claimRecord) {
                $lockedUser = User::lockForUpdate()->find($user->id);

                $packet = RedPacket::lockForUpdate()
                    ->where('id', $packetId)
                    ->where('status', 'active')
                    ->where('remaining_count', '>', 0)
                    ->where(function ($q) {
                        $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->first();

                if (!$packet) return;

                // Race-condition guard inside the lock
                if (RedPacketClaim::where('red_packet_id', $packetId)->where('user_id', $lockedUser->id)->exists()) {
                    $packet = null;
                    return;
                }

                $claimAmount = $this->calculateLuckyAmount(
                    (float) $packet->remaining_amount_trx,
                    (int)   $packet->remaining_count
                );

                $packet->remaining_count      -= 1;
                $packet->remaining_amount_trx  = round(
                    max(0, (float) $packet->remaining_amount_trx - $claimAmount), 8
                );
                $packet->save();

                $claimRecord = RedPacketClaim::create([
                    'red_packet_id' => $packetId,
                    'user_id'       => $lockedUser->id,
                    'telegram_id'   => (string) $lockedUser->telegram_id,
                    'status'        => 'credited',
                    'reward_trx'    => $claimAmount,
                    'credited_at'   => now(),
                ]);

                $lockedUser->increment('balance', $claimAmount);

                app(\App\Services\TransactionService::class)->createTransaction(
                    $lockedUser,
                    'red_packet_reward',
                    $claimAmount,
                    "Red Packet reward – {$packet->from_name}",
                    "rp_claim_{$claimRecord->id}"
                );
            });
        } catch (\Throwable $e) {
            Log::error('Red packet deep-link claim failed: ' . $e->getMessage());
            $this->telegram->sendMessage($chatId, '❌ Something went wrong. Please try again.');
            $this->handleStart($user, $chatId);
            return;
        }

        if (!$packet || !$claimRecord) {
            $this->telegram->sendMessage($chatId, '❌ This red packet has expired or has no remaining slots.');
            $this->handleStart($user, $chatId);
            return;
        }

        $displayId = $packet->displayId();
        $fromName  = htmlspecialchars($packet->from_name, ENT_XML1);
        $reward    = number_format((float) $claimAmount, 8, '.', '');

        $this->telegram->sendMessage(
            $chatId,
            "🧧 <b>Red Packet Claimed!</b>\n\n" .
            "You've claimed Red Packet #{$displayId} from <b>{$fromName}</b>.\n\n" .
            "✅ <b>{$reward} TRX</b> has been added to your balance!"
        );

        $this->quests()->track($user, 'collect_5_red_packets', 1, 'rp_claim_' . $claimRecord->id . '_' . $user->id);

        $this->handleStart($user, $chatId);
    }

    /**
     * Claim a personal red packet via its unique token (/start rp_{token}).
     */
    private function handleClaimRedPacketByToken(User $user, int $chatId, string $token): void
    {
        $packet = RedPacket::where('claim_token', $token)->first();

        if (!$packet) {
            $this->telegram->sendMessage($chatId,
                "⚠️ <b>Invalid Red Packet</b>\n\n" .
                "This Red Packet link is invalid or no longer available."
            );
            $this->handleStart($user, $chatId);
            return;
        }

        // Sender cannot claim their own packet
        if ($packet->created_by_user_id && (int) $packet->created_by_user_id === $user->id) {
            $this->telegram->sendMessage($chatId,
                "⚠️ <b>Cannot Claim Own Red Packet</b>\n\n" .
                "You cannot claim a Red Packet that you created."
            );
            $this->handleStart($user, $chatId);
            return;
        }

        // Already claimed by this user
        if (RedPacketClaim::where('red_packet_id', $packet->id)->where('user_id', $user->id)->exists()) {
            $this->telegram->sendMessage($chatId,
                "⚠️ <b>Already Claimed</b>\n\n" .
                "You have already claimed this Red Packet."
            );
            $this->handleStart($user, $chatId);
            return;
        }

        // Packet no longer available
        if (!$packet->isAvailable()) {
            $reason = $packet->remaining_count <= 0 ? 'already been claimed' : 'expired';
            $this->telegram->sendMessage($chatId,
                "⚠️ <b>Red Packet Unavailable</b>\n\n" .
                "This Red Packet has {$reason} and is no longer available."
            );
            $this->handleStart($user, $chatId);
            return;
        }

        $claimAmount  = null;
        $claimRecord  = null;
        $lockedPacket = null;
        $attachSender = null;

        try {
            DB::transaction(function () use ($packet, $user, &$claimAmount, &$claimRecord, &$lockedPacket, &$attachSender) {
                $lockedPacket = RedPacket::lockForUpdate()
                    ->where('claim_token', $packet->claim_token)
                    ->where('status', 'active')
                    ->where('remaining_count', '>', 0)
                    ->where(function ($q) {
                        $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->first();

                if (!$lockedPacket) return;

                // Race-condition guard inside lock
                if (RedPacketClaim::where('red_packet_id', $lockedPacket->id)->where('user_id', $user->id)->exists()) {
                    $lockedPacket = null;
                    return;
                }

                $lockedUser = User::lockForUpdate()->find($user->id);

                // Personal packets have total_count=1; the full reward_trx is theirs
                $claimAmount = (float) $lockedPacket->reward_trx;

                $lockedPacket->remaining_count      -= 1;
                $lockedPacket->remaining_amount_trx  = round(
                    max(0, (float) $lockedPacket->remaining_amount_trx - $claimAmount), 8
                );
                $lockedPacket->save();

                $claimRecord = RedPacketClaim::create([
                    'red_packet_id' => $lockedPacket->id,
                    'user_id'       => $lockedUser->id,
                    'telegram_id'   => (string) $lockedUser->telegram_id,
                    'status'        => 'credited',
                    'reward_trx'    => $claimAmount,
                    'credited_at'   => now(),
                ]);

                $lockedUser->increment('balance', $claimAmount);

                app(\App\Services\TransactionService::class)->createTransaction(
                    $lockedUser,
                    'red_packet_reward',
                    $claimAmount,
                    "Red Packet reward – {$lockedPacket->from_name}",
                    "rp_claim_{$claimRecord->id}"
                );

                // Flag referral attachment if claimer has no existing referral chain
                if (!$lockedUser->referral_parent_id && !$lockedUser->referred_by && $lockedPacket->created_by_user_id) {
                    $attachSender = User::find($lockedPacket->created_by_user_id);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Red packet token claim failed: ' . $e->getMessage());
            $this->telegram->sendMessage($chatId, '❌ Something went wrong. Please try again.');
            $this->handleStart($user, $chatId);
            return;
        }

        if (!$lockedPacket || !$claimRecord) {
            $this->telegram->sendMessage($chatId,
                "⚠️ <b>Red Packet Unavailable</b>\n\n" .
                "This Red Packet has already been claimed or is no longer available."
            );
            $this->handleStart($user, $chatId);
            return;
        }

        // Attach claimer as referral of sender (best-effort, outside transaction)
        if ($attachSender && $attachSender->id !== $user->id) {
            try {
                $user->update(['referred_by' => $attachSender->referral_code]);
                $this->referralService->finalizeReferral($user->fresh());
            } catch (\Throwable $e) {
                Log::warning('Red packet referral attachment failed: ' . $e->getMessage());
            }
        }

        $fromName = htmlspecialchars($lockedPacket->from_name, ENT_XML1);
        $reward   = number_format((float) $claimAmount, 8, '.', '');

        $this->telegram->sendMessage(
            $chatId,
            "🧧 <b>Red Packet Opened!</b>\n\n" .
            "You've received a Red Packet from <b>{$fromName}</b>!\n\n" .
            "🎉 You got <b>{$reward} TRX</b>!\n\n" .
            "✅ <b>{$reward} TRX</b> has been added to your balance!"
        );

        // Update batch claimed_count and check completion
        if ($lockedPacket->batch_id) {
            try {
                $batch = RedPacketBatch::find($lockedPacket->batch_id);
                if ($batch) {
                    $batch->increment('claimed_count');
                    $batch->refresh();
                    if ($batch->claimed_count >= $batch->packet_count) {
                        $batch->update(['status' => 'completed']);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Red packet batch update failed: ' . $e->getMessage());
            }
        }

        // Track claim activity
        $this->redPackets()->trackRedPacketClaim($user, $lockedPacket);

        $this->quests()->track($user, 'collect_5_red_packets', 1, 'rp_claim_' . $claimRecord->id . '_' . $user->id);

        $this->handleStart($user, $chatId);
    }

    private function handleClaimRedPacketCallback(User $user, int $chatId, string $callbackId, int $packetId): void
    {
        $alreadyClaimed = RedPacketClaim::where('red_packet_id', $packetId)
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyClaimed) {
            $this->telegram->answerCallbackQuery($callbackId, '✅ You already claimed this red packet!', true);
            return;
        }

        $claimAmount = null;
        $packet      = null;
        $claimRecord = null;

        try {
            DB::transaction(function () use ($packetId, $user, &$claimAmount, &$packet, &$claimRecord) {
                $lockedUser = User::lockForUpdate()->find($user->id);

                $packet = RedPacket::lockForUpdate()
                    ->where('id', $packetId)
                    ->where('status', 'active')
                    ->where('remaining_count', '>', 0)
                    ->where(function ($q) {
                        $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->first();

                if (!$packet) return;

                if (RedPacketClaim::where('red_packet_id', $packetId)->where('user_id', $lockedUser->id)->exists()) {
                    $packet = null;
                    return;
                }

                $claimAmount = $this->calculateLuckyAmount(
                    (float) $packet->remaining_amount_trx,
                    (int)   $packet->remaining_count
                );

                $packet->remaining_count      -= 1;
                $packet->remaining_amount_trx  = round(
                    max(0, (float) $packet->remaining_amount_trx - $claimAmount), 8
                );
                $packet->save();

                $claimRecord = RedPacketClaim::create([
                    'red_packet_id' => $packetId,
                    'user_id'       => $lockedUser->id,
                    'telegram_id'   => (string) $lockedUser->telegram_id,
                    'status'        => 'credited',
                    'reward_trx'    => $claimAmount,
                    'credited_at'   => now(),
                ]);

                $lockedUser->increment('balance', $claimAmount);

                app(\App\Services\TransactionService::class)->createTransaction(
                    $lockedUser,
                    'red_packet_reward',
                    $claimAmount,
                    "Red Packet reward – {$packet->from_name}",
                    "rp_claim_{$claimRecord->id}"
                );
            });
        } catch (\Throwable $e) {
            Log::error('Red packet callback claim failed: ' . $e->getMessage());
            $this->telegram->answerCallbackQuery($callbackId, '❌ Failed to claim. Please try again.', true);
            return;
        }

        if (!$packet || !$claimRecord) {
            $this->telegram->answerCallbackQuery($callbackId, '❌ This red packet has expired or has no remaining slots.', true);
            return;
        }

        $displayId = $packet->displayId();
        $fromName  = htmlspecialchars($packet->from_name, ENT_XML1);
        $reward    = number_format((float) $claimAmount, 8, '.', '');

        $this->telegram->answerCallbackQuery($callbackId, "🧧 Claimed! +{$reward} TRX added to your balance!");

        $this->telegram->sendMessage(
            $chatId,
            "🧧 <b>Red Packet Claimed!</b>\n\n" .
            "You've claimed Red Packet #{$displayId} from <b>{$fromName}</b>.\n\n" .
            "✅ <b>{$reward} TRX</b> has been added to your balance!"
        );

        $this->quests()->track($user, 'collect_5_red_packets', 1, 'rp_claim_' . $claimRecord->id . '_' . $user->id);
    }

    // ─── Admin Red Packet Task claiming ───────────────────────────────────────

    private function handleClaimAdminRedPacketTask(User $user, int $chatId, int $taskId): void
    {
        $task = AdminRedPacketTask::find($taskId);

        if (!$task || !$task->isActive()) {
            $this->telegram->sendMessage($chatId,
                "⚠️ <b>Not Available</b>\n\n" .
                "This admin reward pool is no longer active or has been fully claimed."
            );
            $this->handleStart($user, $chatId);
            return;
        }

        $result = $this->redPackets()->claimAdminTask($user, $task);

        if (!$result['success']) {
            $message = match ($result['message']) {
                'already_claimed'  => "✅ <b>Already Claimed</b>\n\nYou have already claimed this admin reward pool.",
                'task_not_active'  => "⚠️ <b>Not Available</b>\n\nThis reward pool has been fully claimed or deactivated.",
                default            => "❌ Something went wrong. Please try again.",
            };
            $this->telegram->sendMessage($chatId, $message);
            $this->handleStart($user, $chatId);
            return;
        }

        $reward = number_format((float) $result['amount'], 8, '.', '');
        $title  = $task->title ? htmlspecialchars($task->title, ENT_XML1) : 'Admin Reward Pool';

        $this->telegram->sendMessage(
            $chatId,
            "🧧 <b>Red Packet Reward Claimed</b>\n\n" .
            "You have successfully claimed a Red Packet reward from <b>{$title}</b>.\n\n" .
            "💰 <b>Reward Received:</b> {$reward} TRX\n\n" .
            "✅ The reward has been added to your account balance."
        );

        $this->handleStart($user, $chatId);
    }

    private function handleClaimAdminTaskCallback(User $user, int $chatId, string $callbackId, int $taskId): void
    {
        $task = AdminRedPacketTask::find($taskId);

        if (!$task || !$task->isActive()) {
            $this->telegram->answerCallbackQuery($callbackId, '⚠️ This reward pool is no longer available.', true);
            return;
        }

        $result = $this->redPackets()->claimAdminTask($user, $task);

        if (!$result['success']) {
            $msg = $result['message'] === 'already_claimed'
                ? '✅ You already claimed this reward pool!'
                : '⚠️ Reward pool is no longer available.';
            $this->telegram->answerCallbackQuery($callbackId, $msg, true);
            return;
        }

        $reward = number_format((float) $result['amount'], 8, '.', '');
        $this->telegram->answerCallbackQuery($callbackId, "🧧 Claimed! +{$reward} TRX added to your balance!");

        $title = $task->title ? htmlspecialchars($task->title, ENT_XML1) : 'Admin Reward Pool';
        $this->telegram->sendMessage(
            $chatId,
            "🧧 <b>Red Packet Reward Claimed</b>\n\n" .
            "You have successfully claimed a Red Packet reward from <b>{$title}</b>.\n\n" .
            "💰 <b>Reward Received:</b> {$reward} TRX\n\n" .
            "✅ The reward has been added to your account balance."
        );
    }
}
