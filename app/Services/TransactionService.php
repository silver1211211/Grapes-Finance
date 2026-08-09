<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;

class TransactionService
{
    public function createTransaction(
        User $user,
        string $type,
        float $amount,
        string $description,
        string $reference = null,
        array $metadata = []
    ): Transaction {
        $reference = $reference ?? $this->generateReference($type);

        $this->ensureUniqueReference($reference);

        $balanceBefore = (float) $user->balance;
        $balanceAfter = $balanceBefore + $amount;

        return Transaction::create([
            'user_id' => $user->id,
            'telegram_id' => $user->telegram_id,
            'type' => $type,
            'amount' => $amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'description' => $description,
            'reference' => $reference,
            'metadata' => $metadata ?: null,
        ]);
    }

    public function preventDuplicateReference(string $reference): bool
    {
        return Transaction::where('reference', $reference)->exists();
    }

    public function generateReference(string $prefix = 'txn'): string
    {
        return strtolower($prefix) . '_' . Str::random(16) . '_' . time();
    }

    private function ensureUniqueReference(string $reference): void
    {
        if ($this->preventDuplicateReference($reference)) {
            throw new \RuntimeException("Transaction reference [{$reference}] already exists.");
        }
    }
}
