<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'min_amount',
        'max_amount',
        'duration_hours',
        'return_percent',
        'daily_display_percent',
        'payment_schedule_text',
        'status',
    ];

    protected $casts = [
        'min_amount' => 'decimal:8',
        'max_amount' => 'decimal:8',
        'return_percent' => 'decimal:2',
        'daily_display_percent' => 'decimal:2',
    ];

    public function investments(): HasMany
    {
        return $this->hasMany(Investment::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function getMaxDisplayAttribute(): string
    {
        return $this->max_amount ? number_format($this->max_amount, 0) : 'unlimited';
    }
}
