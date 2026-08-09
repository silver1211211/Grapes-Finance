<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class User extends Model
{
    protected $fillable = [
        'telegram_id',
        'username',
        'first_name',
        'last_name',
        'balance',
        'withdrawal_limit_bonus',
        'promotional_points',
        'referral_code',
        'referred_by',
        'referral_parent_id',
        'channel_joined',
        'welcome_bonus_claimed',
        'last_daily_bonus_at',
        'status',
        'bot_access_status',
        'bot_access_checked_at',
        'wallet_address',
        'is_premium', 'premium_activated_at', 'premium_source',
        'lucky_draw_credits',
    ];

    protected $casts = [
        'balance'                => 'decimal:8',
        'withdrawal_limit_bonus' => 'decimal:8',
        'promotional_points'     => 'decimal:8',
        'channel_joined'       => 'boolean',
        'welcome_bonus_claimed'=> 'boolean',
        'last_daily_bonus_at'  => 'datetime',
        'is_premium' => 'boolean',
        'premium_activated_at' => 'datetime',
        'lucky_draw_credits' => 'integer',
        'bot_access_checked_at' => 'datetime',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class);
    }

    public function investments(): HasMany
    {
        return $this->hasMany(Investment::class);
    }

    public function referralParent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referral_parent_id');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function isBanned(): bool
    {
        return $this->status === 'banned';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isPremium(): bool { return (bool) $this->is_premium; }
}
