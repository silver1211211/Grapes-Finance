<?php

namespace App\Services;

use App\Jobs\SendInvestmentChannelNotificationsJob;
use App\Models\User;
use App\Models\Plan;
use App\Models\Investment;
use App\Models\PendingReinvestment;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class InvestmentService
{
    public function __construct(
        private TelegramService $telegram,
        private UserService $userService,
        private TransactionService $transactionService,
        private SettingsService $settings,
        private NotificationService $notificationService,
        private PiggyBankService $piggyBankService,
    ) {}

    public function showReinvest(User $user, int $chatId): void
    {
        $available = $this->availableReinvestmentBalance($user);
        $plans = Plan::where('status', 'active')->orderBy('min_amount')->get();

        $text = "🌿 <b>LIQUIDITY FARMING</b>\n";
        $text .= "Maximise capital efficiency with permissionless loans, leveraged positions & automated strategies.\n\n";

        $emojis = ['🍷', '🥤', '🍾', '🍇'];
        foreach ($plans as $i => $plan) {
            $emoji = $emojis[$i] ?? '🌿';
            $maxText = $plan->max_amount ? number_format($plan->max_amount, 0) . ' TRX' : 'unlimited TRX';
            $text .= "{$emoji} <b>{$plan->name}</b>\n";
            $text .= "{$emoji} Deposit " . number_format($plan->min_amount, 0) . " - {$maxText}\n";
            $text .= "{$emoji} Paid {$plan->duration_hours} hour" . ($plan->duration_hours > 1 ? 's' : '') . " later\n";
            $text .= "{$emoji} {$plan->return_percent}% returns after {$plan->duration_hours} hour" . ($plan->duration_hours > 1 ? 's' : '') . "\n\n";
        }

        $text .= "Enter the amount you wish to reinvest from your balance below.";

        $keyboard = [
            'keyboard' => [
                [['text' => '1'], ['text' => (string) round($available * 0.5, 8)], ['text' => (string) $available]],
                [['text' => 'Back 🍇']],
            ],
            'resize_keyboard' => true,
            'one_time_keyboard' => false,
        ];

        $this->telegram->sendMessage($chatId, $text, ['reply_markup' => $keyboard]);

        $prompt = "✅ Send the amount you want to reinvest, between 1 and " . number_format($available, 8) . " TRX.\n\n";
        $prompt .= "Withdrawable Balance: " . number_format((float) $user->balance, 8) . " TRX\n";
        $prompt .= "Promotional Points (PP): " . number_format((float) $user->promotional_points, 8) . " TRX\n\n";
        $prompt .= "Choose one of the following amounts, or send a custom amount here.";

        $this->telegram->sendMessage($chatId, $prompt);
    }

    public function handleReinvestAmount(User $user, float $amount, int $chatId): void
    {
        if ($amount <= 0) {
            $this->telegram->sendMessage($chatId, '❌ Amount must be greater than 0.');
            return;
        }

        $available = $this->availableReinvestmentBalance($user);
        if (round($amount, 8) > $available) {
            $this->telegram->sendMessage($chatId, '❌ Insufficient balance. Your available reinvestment balance is ' . number_format($available, 8) . ' TRX.');
            return;
        }

        $plan = $this->detectPlan($amount);

        if (!$plan) {
            $this->telegram->sendMessage($chatId, '❌ No active plan available for this amount. Minimum is 1 TRX.');
            return;
        }

        $expectedReturn = $amount * ($plan->return_percent / 100);
        $dueAt = now()->addHours($plan->duration_hours);
        $token = Str::uuid()->toString();
        $expiresAt = now()->addMinutes(10);

        // Cancel previous pending reinvestments for this user
        PendingReinvestment::where('telegram_id', $user->telegram_id)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled']);

        PendingReinvestment::create([
            'user_id' => $user->id,
            'telegram_id' => $user->telegram_id,
            'amount' => $amount,
            'plan_id' => $plan->id,
            'expected_return' => $expectedReturn,
            'duration_hours' => $plan->duration_hours,
            'due_at' => $dueAt,
            'token' => $token,
            'status' => 'pending',
            'expires_at' => $expiresAt,
        ]);

        $days         = $plan->duration_hours / 24;
        $daysText     = ($days == floor($days)) ? number_format($days, 0) : rtrim(number_format($days, 1), '0');
        $dailyPct     = number_format($plan->return_percent / ($plan->duration_hours / 24), 2);
        $payoutPct    = number_format($plan->return_percent, 2);
        $amtFmt       = number_format($amount, 2);
        $returnFmt    = number_format($expectedReturn, 2);
        $hours        = $plan->duration_hours;

        $text  = "You will deposit <b>{$amtFmt} TRX</b> and receive a total returns of <b>{$returnFmt} TRX</b> at the end of <b>{$daysText} days</b>, and this plan will pay you <b>{$payoutPct}% every {$hours} hours</b>.\n\n";
        $text .= "💰 <b>Deposit Amount:</b> {$amtFmt} TRX\n";
        $text .= "📊 <b>Investment Plan:</b> {$dailyPct}% daily for {$daysText} days\n";
        $text .= "✅ <b>Total profits:</b> {$returnFmt} TRX\n\n";
        $text .= "🕐 <b>{$returnFmt} TRX</b> will be credited every {$hours} hours\n";
        $text .= "<i>Your first payment will be credited to your account after {$hours} hours.</i>";

        $keyboard = [
            'inline_keyboard' => [
                [
                    ['text' => 'Confirm Reinvest', 'callback_data' => "confirm_reinvest:{$token}"],
                ]
            ]
        ];

        $this->telegram->sendMessage($chatId, $text, ['reply_markup' => $keyboard]);
    }

    public function confirmReinvest(User $user, string $token, string $callbackQueryId, int $chatId): void
    {
        $result = DB::transaction(function () use ($user, $token) {
            $pending = PendingReinvestment::where('token', $token)
                ->where('telegram_id', $user->telegram_id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();

            if (!$pending) {
                return ['success' => false, 'message' => 'Confirmation not found or already processed.'];
            }

            if ($pending->isExpired()) {
                $pending->update(['status' => 'expired']);
                return ['success' => false, 'message' => 'This confirmation has expired. Please start again.'];
            }

            // Duplicate prevention: check if investment with same token ref exists
            $investRef = "reinvest_{$token}";
            if (Transaction::where('reference', $investRef)->exists()) {
                return ['success' => false, 'message' => 'Already processed.'];
            }

            $freshUser = User::lockForUpdate()->find($user->id);

            $amount = round((float) $pending->amount, 8);
            $withdrawableBefore = round((float) $freshUser->balance, 8);
            $promotionalBefore = round((float) $freshUser->promotional_points, 8);
            $available = round($withdrawableBefore + $promotionalBefore, 8);

            if ($available < $amount) {
                return ['success' => false, 'message' => 'Insufficient balance.'];
            }

            // Promotional Points are restricted to reinvestment, so consume them
            // first. Any remainder is deducted from the withdrawable balance.
            $allocation = $this->allocateReinvestmentFunds($withdrawableBefore, $promotionalBefore, $amount);
            $promotionalUsed = $allocation['promotional_points_used'];
            $withdrawableUsed = $allocation['withdrawable_used'];
            $withdrawableAfter = round($withdrawableBefore - $withdrawableUsed, 8);
            $promotionalAfter = round($promotionalBefore - $promotionalUsed, 8);

            Transaction::create([
                'user_id' => $freshUser->id,
                'telegram_id' => $freshUser->telegram_id,
                'type' => 'reinvestment',
                'amount' => -$amount,
                'balance_before' => $withdrawableBefore,
                'balance_after' => $withdrawableAfter,
                'description' => "Reinvested in {$pending->plan->name} plan",
                'reference' => $investRef,
                'metadata' => [
                    'withdrawable_used' => $withdrawableUsed,
                    'promotional_points_used' => $promotionalUsed,
                ],
            ]);
            $freshUser->update([
                'balance' => number_format($withdrawableAfter, 8, '.', ''),
                'promotional_points' => number_format($promotionalAfter, 8, '.', ''),
            ]);

            // Create investment
            $investment = Investment::create([
                'user_id' => $freshUser->id,
                'telegram_id' => $freshUser->telegram_id,
                'plan_id' => $pending->plan_id,
                'amount' => $pending->amount,
                'expected_return' => $pending->expected_return,
                'duration_hours' => $pending->duration_hours,
                'due_at' => $pending->due_at,
                'status' => 'pending',
                'unique_reference' => "investment_{$token}",
            ]);

            $pending->update(['status' => 'confirmed', 'confirmed_at' => now()]);
            $this->piggyBankService->accrue($freshUser, (float) $pending->amount);
            app(VaultService::class)->unlockFromReinvestment($freshUser, (float) $pending->amount, $investment->id);

            return ['success' => true, 'investment' => $investment, 'plan' => $pending->plan];
        });

        $this->telegram->answerCallbackQuery($callbackQueryId, $result['message'] ?? '');

        if ($result['success']) {
            $investment  = $result['investment'];
            $plan        = $investment->plan;
            $durationH   = (int) $plan->duration_hours;
            $dailyPct    = number_format((float) $plan->daily_display_percent, 0);
            $returnPct   = number_format((float) $plan->return_percent, 2);
            $amount      = number_format((float) $investment->amount, 8);
            $expected    = number_format((float) $investment->expected_return, 8);
            $piggyBank   = number_format((float) $investment->amount * 5, 8);

            $text  = "✅ <b>New Reinvestment Started</b>\n\n";
            $text .= "Congratulations on starting your investment journey with us! Here are the key details of your investment:\n\n";
            $text .= "📅 <b>Investment Initiated</b>\n";
            $text .= "<b>Duration:</b> {$durationH} hours (with a daily return of {$dailyPct}%)\n";
            $text .= "<b>Payment Schedule:</b> Receive {$returnPct}% every {$durationH} hours\n";
            $text .= "<b>Your Investment:</b> {$amount} TRX\n";
            $text .= "<b>Expected Return:</b> {$expected} TRX\n\n";
            $text .= "<i>Thank you for choosing us to grow your investment! Stay tuned for regular updates.</i>\n\n";
            $text .= "----------\n";
            $text .= "⭐ <b>Want to boost the speed of your investment returns?</b> Send /boost to learn more.\n\n";
            $text .= "💲 {$piggyBank} TRX has been added to your Piggy Bank. Send /piggybank to learn more.";

            $this->telegram->sendMessage($chatId, $text);

            SendInvestmentChannelNotificationsJob::dispatch($investment->id, 'reinvest');
        } else {
            $this->telegram->sendMessage($chatId, '❌ ' . ($result['message'] ?? 'Something went wrong.'));
        }
    }

    public function createDepositPromotion(User $user, float $depositAmount): Investment
    {
        return DB::transaction(function () use ($user, $depositAmount) {
            $plan = $this->detectPlan($depositAmount);

            $promotedAmount  = round($depositAmount * 4, 8);   // deposit + 300% bonus
            $expectedReturn  = round($promotedAmount * 1.35, 8);
            $durationHours   = $plan ? $plan->duration_hours : 1;
            $dueAt           = now()->addHours($durationHours);
            $ref             = 'deposit_promo_' . $user->telegram_id . '_' . now()->timestamp;

            return Investment::create([
                'user_id'          => $user->id,
                'telegram_id'      => $user->telegram_id,
                'plan_id'          => $plan->id,
                'amount'           => $promotedAmount,
                'expected_return'  => $expectedReturn,
                'duration_hours'   => $durationHours,
                'due_at'           => $dueAt,
                'status'           => 'pending',
                'unique_reference' => $ref,
                'metadata'         => [
                    'original_deposit' => $depositAmount,
                    'bonus_percent'    => 300,
                    'type'             => 'deposit_promotion',
                ],
            ]);
        });
    }

    public function processDueInvestment(Investment $investment): bool
    {
        $credited = DB::transaction(function () use ($investment) {
            $investment = Investment::lockForUpdate()->find($investment->id);

            if (!$investment || $investment->status !== 'pending' || $investment->due_at->isFuture()) {
                return false;
            }

            $creditRef = "investment_payout_{$investment->unique_reference}";

            if (Transaction::where('reference', $creditRef)->exists()) {
                $investment->update(['status' => 'paid', 'paid_at' => now()]);
                return false;
            }

            $user = User::lockForUpdate()->find($investment->user_id);
            if (!$user) {
                $investment->update(['status' => 'failed']);
                return false;
            }

            $this->transactionService->createTransaction(
                $user,
                'investment_payout',
                (float) $investment->expected_return,
                'Investment payout from ' . ($investment->plan->name ?? 'plan'),
                $creditRef
            );

            $user->increment('balance', (float) $investment->expected_return);
            $investment->update(['status' => 'paid', 'paid_at' => now()]);

            return true;
        });

        // Notify user on successful payout (outside DB transaction to avoid delays)
        if ($credited) {
            try {
                $investment->refresh();
                $payout = number_format((float) $investment->expected_return, 8);
                $this->telegram->sendMessage(
                    $investment->telegram_id,
                    "🌟 <b>Investment Plan Completed! 🌟</b>\n\n" .
                    "Congratulations! Your investment plan has matured, and <b>{$payout} TRX</b> has been added to your account. 🚀\n\n" .
                    "✅ Check your account to see the growth. Use the /balance command to view your updated balance instantly.\n\n" .
                    "🔄 Looking to invest again? Tap /reinvest to reinvest your earnings and maximize your returns! Explore our latest investment opportunities now.\n\n" .
                    "Need assistance or have questions? Our support team is here for you. Thank you for choosing us for your investment journey. Let's continue to grow together!\n\n" .
                    "🔗 <b>Quick Commands:</b>\n" .
                    "/balance - View your current account balance.\n" .
                    "/reinvest - Quickly reinvest your earnings.",
                    [
                        'reply_markup' => [
                            'inline_keyboard' => [
                                [
                                    ['text' => '💰 Check Balance', 'callback_data' => 'payout_balance'],
                                    ['text' => '🍷 Reinvest Now',  'callback_data' => 'payout_reinvest'],
                                ],
                            ],
                        ],
                    ]
                );
            } catch (\Throwable $e) {
                Log::warning("Failed to send payout notification for investment #{$investment->id}: " . $e->getMessage());
            }
        }

        return $credited;
    }

    public function getYieldCalculation(float $amount): ?array
    {
        $plan = $this->detectPlan($amount);

        if (!$plan) {
            return null;
        }

        $isPromotion    = $amount >= 3500;
        $investedAmount = $isPromotion ? $amount * 4 : $amount;
        $totalPayout    = round($investedAmount * 1.35, 8);
        $profit         = round($totalPayout - $amount, 8);
        $durationDays   = round($plan->duration_hours / 24, 4);

        return [
            'plan'                 => $plan,
            'deposit_amount'       => $amount,
            'is_promotion'         => $isPromotion,
            'invested_amount'      => $investedAmount,
            'total_payout'         => $totalPayout,
            'profit'               => $profit,
            'duration_days'        => $durationDays,
            'duration_hours'       => $plan->duration_hours,
            'daily_display_percent'=> (float) $plan->daily_display_percent,
        ];
    }

    public function createRegularDeposit(User $user, float $depositAmount): Investment
    {
        return DB::transaction(function () use ($user, $depositAmount) {
            $plan = $this->detectPlan($depositAmount);

            if (!$plan) {
                throw new \RuntimeException("No active plan found for amount {$depositAmount} TRX.");
            }

            $expectedReturn = round($depositAmount * 1.35, 8);
            $dueAt          = now()->addHours($plan->duration_hours);
            $ref            = 'deposit_' . $user->telegram_id . '_' . now()->timestamp;

            return Investment::create([
                'user_id'          => $user->id,
                'telegram_id'      => $user->telegram_id,
                'plan_id'          => $plan->id,
                'amount'           => $depositAmount,
                'expected_return'  => $expectedReturn,
                'duration_hours'   => $plan->duration_hours,
                'due_at'           => $dueAt,
                'status'           => 'pending',
                'unique_reference' => $ref,
                'metadata'         => ['type' => 'deposit'],
            ]);
        });
    }

    public function createInvestmentFromDeposit(User $user, \App\Models\Deposit $deposit): Investment
    {
        $amount = (float) $deposit->amount;
        $plan = $this->detectPlan($amount);

        if (!$plan) {
            throw new \RuntimeException("No active plan found for deposit amount {$amount} TRX.");
        }

        $ref = "deposit_investment_{$deposit->id}";
        $existing = Investment::where('unique_reference', $ref)->first();

        if ($existing) {
            return $existing;
        }

        return Investment::create([
            'user_id' => $user->id,
            'telegram_id' => $user->telegram_id,
            'plan_id' => $plan->id,
            'amount' => $amount,
            'expected_return' => round($amount * ((float) $plan->return_percent / 100), 8),
            'duration_hours' => $plan->duration_hours,
            'due_at' => now()->addHours($plan->duration_hours),
            'status' => 'pending',
            'unique_reference' => $ref,
            'metadata' => [
                'type' => 'auto_deposit_investment',
                'deposit_id' => $deposit->id,
                'deposit_reference' => $deposit->reference,
                'pay_currency' => $deposit->pay_currency,
            ],
        ]);
    }

    public function secondDepositPromotion(User $user, float $realTrx, int $currentDepositId): array
    {
        $priorSuccessfulDeposits = \App\Models\Deposit::where('user_id', $user->id)
            ->where('id', '<>', $currentDepositId)
            ->where('status', 'success')
            ->where('credited', true)
            ->count();
        $eligible = $priorSuccessfulDeposits === 1 && $realTrx >= 300;

        return [
            'eligible' => $eligible,
            'investment_amount' => $eligible ? round($realTrx * 1.80, 8) : $realTrx,
            'bonus_trx' => $eligible ? round($realTrx * 0.80, 8) : 0.0,
        ];
    }

    public function advertisedDepositPromotion(float $realTrx): array
    {
        $eligible=$realTrx>=3500;
        return ['eligible'=>$eligible,'investment_amount'=>$eligible?round($realTrx*4,8):$realTrx,'bonus_trx'=>$eligible?round($realTrx*3,8):0.0];
    }

    public function depositInvestmentMessage(Investment $investment): string
    {
        $investment->loadMissing('plan');

        $plan = $investment->plan;
        $durationH = (int) $investment->duration_hours;
        $dailyPct = number_format((float) $plan->daily_display_percent, 0);
        $returnPct = number_format((float) $plan->return_percent, 2);
        $amount = number_format((float) $investment->amount, 8, '.', '');
        $vaultBonus=rtrim(rtrim(number_format((float)($investment->metadata['vault_locked_bonus_trx']??((float)$investment->amount*2)),8,'.',''),'0'),'.');
        $expectedDisplay = (float) $investment->amount * ((float) $plan->return_percent / 100);
        $expected = rtrim(rtrim(number_format($expectedDisplay, 10, '.', ''), '0'), '.');

        return "✅ <b>New Deposit Received</b>\n\n" .
            "Congratulations on starting your investment journey with us! Here are the key details of your investment:\n\n" .
            "📅 <b>Investment Initiated</b>\n" .
            "<b>Duration:</b> {$durationH} hours (with a daily return of {$dailyPct}%)\n" .
            "<b>Payment Schedule:</b> Receive {$returnPct}% every {$durationH} hours\n" .
            "<b>Your Investment:</b> {$amount} TRX\n" .
            "<b>Expected Return:</b> {$expected} TRX\n\n" .
            "<i>Thank you for choosing us to grow your investment! Stay tuned for regular updates.</i>\n\n" .
            "----------\n" .
            "⭐ <b>Want to boost the speed of your investment returns?</b> Send /boost to learn more.\n\n" .
            "🎯 <b>Don’t forget to claim your daily quests!</b> Send /dailyquests to claim.\n\n" .
            "🔒 <b>{$vaultBonus} TRX</b> bonus have been added to your vault. Send /vault to view your vault balance.";
    }

    private function detectPlan(float $amount): ?Plan
    {
        return Plan::where('status', 'active')
            ->where('min_amount', '<=', $amount)
            ->where(function ($q) use ($amount) {
                $q->whereNull('max_amount')->orWhere('max_amount', '>=', $amount);
            })
            ->orderBy('min_amount', 'desc')
            ->first();
    }

    private function availableReinvestmentBalance(User $user): float
    {
        return round((float) $user->balance + (float) $user->promotional_points, 8);
    }

    private function allocateReinvestmentFunds(float $withdrawable, float $promotionalPoints, float $amount): array
    {
        $promotionalUsed = round(min($promotionalPoints, $amount), 8);

        return [
            'promotional_points_used' => $promotionalUsed,
            'withdrawable_used' => round($amount - $promotionalUsed, 8),
        ];
    }
}
