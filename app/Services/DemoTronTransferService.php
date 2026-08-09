<?php

namespace App\Services;

use App\Models\DemoBlockchainTransfer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DemoTronTransferService
{
    public function claim(string $type, float $minimum, float $maximum, Carbon $targetAt, Carbon $closesAt): ?DemoBlockchainTransfer
    {
        if (!in_array($type, ['deposit', 'withdrawal'], true)) {
            throw new \InvalidArgumentException('Only demo deposits and withdrawals can claim TRON transfers.');
        }

        return DB::transaction(function () use ($type, $minimum, $maximum, $targetAt, $closesAt) {
            $visibleThrough = now()->lessThan($closesAt) ? now() : $closesAt;
            $candidates = DemoBlockchainTransfer::query()
                ->whereNull('consumed_at')
                ->whereBetween('amount', [$minimum, $maximum])
                ->whereBetween('block_timestamp', [$targetAt->copy()->subSeconds(10), $visibleThrough])
                ->lockForUpdate()
                ->get();

            $transfer = $candidates->sortBy(
                fn (DemoBlockchainTransfer $candidate) => abs($candidate->block_timestamp->getTimestampMs() - $targetAt->getTimestampMs())
            )->first();

            if (!$transfer) {
                return null;
            }

            $transfer->forceFill(['consumed_for' => $type, 'consumed_at' => now()])->save();

            return $transfer;
        });
    }

    public function release(DemoBlockchainTransfer $transfer, string $type): void
    {
        DemoBlockchainTransfer::query()
            ->whereKey($transfer->id)
            ->where('consumed_for', $type)
            ->update(['consumed_for' => null, 'consumed_at' => null]);
    }
}
