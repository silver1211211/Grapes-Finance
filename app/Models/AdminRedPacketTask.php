<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdminRedPacketTask extends Model
{
    protected $fillable = [
        'title',
        'total_claims',
        'total_trx_reward_pool',
        'claimed_count',
        'total_claimed_amount',
        'status',
        'claim_link_url',
    ];

    protected $casts = [
        'total_trx_reward_pool' => 'decimal:8',
        'total_claimed_amount'  => 'decimal:8',
    ];

    public function claimRecords(): HasMany
    {
        return $this->hasMany(AdminRedPacketClaim::class);
    }

    // Calculated — never stored in DB
    public function getRemainingClaimsAttribute(): int
    {
        return max(0, $this->total_claims - $this->claimed_count);
    }

    public function getRemainingRewardPoolAttribute(): float
    {
        return max(0.0, (float) $this->total_trx_reward_pool - (float) $this->total_claimed_amount);
    }

    // display_balance is always the remaining pool — no manual input
    public function getDisplayBalanceAttribute(): float
    {
        return $this->remaining_reward_pool;
    }

    public function getRewardPerClaimAttribute(): float
    {
        return $this->total_claims > 0
            ? round((float) $this->total_trx_reward_pool / $this->total_claims, 8)
            : 0.0;
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && $this->claimed_count < $this->total_claims
            && (float) $this->total_claimed_amount < (float) $this->total_trx_reward_pool;
    }

    public function checkAndComplete(): void
    {
        if (
            $this->claimed_count >= $this->total_claims
            || (float) $this->total_claimed_amount >= (float) $this->total_trx_reward_pool
        ) {
            $this->update(['status' => 'completed']);
        }
    }

    public function claimLink(): string
    {
        $bot = config('telegram.bot_username', '');
        return $bot ? "https://t.me/{$bot}?start=claim_art_{$this->id}" : '';
    }
}
