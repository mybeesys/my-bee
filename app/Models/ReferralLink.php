<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReferralLink extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'share_points_reward' => 'integer',
        'signup_points_reward' => 'integer',
        'daily_share_cap' => 'integer',
        'total_shares' => 'integer',
        'total_signups' => 'integer',
        'points_balance' => 'integer',
        'metadata' => 'array',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReferralEvent::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function referredUsers(): HasMany
    {
        return $this->hasMany(User::class, 'referred_by_link_id');
    }

    public function shareReward(): int
    {
        return (int) ($this->share_points_reward ?? config('referrals.share_points_reward'));
    }

    public function signupReward(): int
    {
        return (int) ($this->signup_points_reward ?? config('referrals.signup_points_reward'));
    }

    public function dailyShareCap(): int
    {
        return (int) ($this->daily_share_cap ?? config('referrals.daily_share_cap'));
    }

    public function isGuestOwned(): bool
    {
        return $this->user_id === null;
    }

    public function publicUrl(): string
    {
        return url('/r/'.$this->code);
    }
}
