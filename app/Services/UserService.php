<?php

namespace App\Services;

use App\Models\User;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserService
{
    public function __construct(
        private TransactionService $transactionService,
        private ReferralService $referralService,
    ) {}

    public function registerOrUpdateTelegramUser(array $telegramUser): User
    {
        $telegramId = (string) $telegramUser['id'];

        $user = User::where('telegram_id', $telegramId)->first();

        if ($user) {
            // Update name fields but never reset balance or bonus
            $user->update([
                'username'   => $telegramUser['username'] ?? $user->username,
                'first_name' => $telegramUser['first_name'] ?? $user->first_name,
                'last_name'  => $telegramUser['last_name'] ?? $user->last_name,
            ]);
            return $user;
        }

        // New user — referral handling is done by BotService after this returns
        $user = User::create([
            'telegram_id'       => $telegramId,
            'username'          => $telegramUser['username'] ?? null,
            'first_name'        => $telegramUser['first_name'] ?? null,
            'last_name'         => $telegramUser['last_name'] ?? null,
            'balance'           => 0,
            'promotional_points' => 0,
            'referral_code'     => 'GF' . $telegramId,
            'status'            => 'active',
        ]);

        $this->creditWelcomeBonusIfEligible($user);
        $user->refresh();

        return $user;
    }

    public function creditWelcomeBonusIfEligible(User $user): bool
    {
        if ($user->welcome_bonus_claimed) {
            return false;
        }

        $reference = "welcome_bonus_user_{$user->id}";

        return DB::transaction(function () use ($user, $reference) {
            // Prevent double credit with unique reference
            if (Transaction::where('reference', $reference)->exists()) {
                return false;
            }

            $bonusAmount = 1.0; // 1 TRX welcome bonus

            $user = User::lockForUpdate()->find($user->id);

            if ($user->welcome_bonus_claimed) {
                return false;
            }

            $this->transactionService->createTransaction(
                $user,
                'welcome_bonus',
                $bonusAmount,
                'Welcome bonus for joining Grapes Finance',
                $reference
            );

            $user->increment('balance', $bonusAmount);
            $user->update(['welcome_bonus_claimed' => true]);

            return true;
        });
    }

    public function addBalance(User $user, float $amount, string $type, string $description, string $reference = null): Transaction
    {
        return DB::transaction(function () use ($user, $amount, $type, $description, $reference) {
            $user = User::lockForUpdate()->find($user->id);
            $transaction = $this->transactionService->createTransaction($user, $type, $amount, $description, $reference);
            $user->increment('balance', $amount);
            return $transaction;
        });
    }

    public function subtractBalance(User $user, float $amount, string $type, string $description, string $reference = null): Transaction
    {
        return DB::transaction(function () use ($user, $amount, $type, $description, $reference) {
            $user = User::lockForUpdate()->find($user->id);

            if ((float) $user->balance < $amount) {
                throw new \RuntimeException('Insufficient balance.');
            }

            $transaction = $this->transactionService->createTransaction($user, $type, -$amount, $description, $reference);
            $user->decrement('balance', $amount);
            return $transaction;
        });
    }
}
