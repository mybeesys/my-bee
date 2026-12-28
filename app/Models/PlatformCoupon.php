<?php

namespace App\Models;

use App\Services\SubscriptionPricingService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformCoupon extends BaseModel
{
    use HasFactory;

    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    public const TYPE_PLAN_GRANT = 'plan_grant';

    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
        'value' => 'float',
        'valid_until' => 'datetime',
        'granted_months' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (PlatformCoupon $coupon): void {
            if ($coupon->isPlanGrant()) {
                $coupon->value = 0;

                return;
            }

            $coupon->plan_id = null;
            $coupon->grant_billing_period = null;
            $coupon->granted_months = null;
        });
    }

    public function plan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(PlatformCouponRedemption::class);
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeValid($query)
    {
        return $query
            ->active()
            ->where(function ($builder) {
                $builder
                    ->whereNull('valid_until')
                    ->orWhere('valid_until', '>', now());
            });
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->isPast();
    }

    public function isPercent(): bool
    {
        return $this->type === self::TYPE_PERCENT;
    }

    public function isFixed(): bool
    {
        return $this->type === self::TYPE_FIXED;
    }

    public function isPlanGrant(): bool
    {
        return $this->type === self::TYPE_PLAN_GRANT;
    }

    public function grantedMonths(): int
    {
        return max(0, (int) ($this->granted_months ?? 0));
    }

    public function grantBillingPeriod(): string
    {
        return SubscriptionPricingService::instance()->normalizeBillingPeriod($this->grant_billing_period);
    }
}
