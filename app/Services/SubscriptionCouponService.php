<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Plan;
use App\Models\PlatformCoupon;
use App\Models\PlatformCouponRedemption;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SubscriptionCouponService
{
    public const MAX_PLAN_GRANT_MONTHS = 36;

    public static function instance(): self
    {
        return new self();
    }

    public function hasActiveCoupons(): bool
    {
        return PlatformCoupon::query()->valid()->exists();
    }

    public function findUsable(string $code, Client $client, ?Plan $plan = null): PlatformCoupon
    {
        $normalized = Str::upper(trim($code));

        if ($normalized === '') {
            throw new InvalidArgumentException(__('fields.subscription_coupon_required'));
        }

        /** @var PlatformCoupon|null $coupon */
        $coupon = PlatformCoupon::query()
            ->with('plan')
            ->whereRaw('UPPER(code) = ?', [$normalized])
            ->first();

        if (! $coupon) {
            throw new InvalidArgumentException(__('fields.subscription_coupon_invalid'));
        }

        if (! $coupon->active) {
            throw new InvalidArgumentException(__('fields.subscription_coupon_inactive'));
        }

        if ($coupon->isExpired()) {
            throw new InvalidArgumentException(__('fields.subscription_coupon_expired'));
        }

        if ($coupon->isPlanGrant()) {
            $this->assertPlanGrantConfigured($coupon);

            if ($plan !== null) {
                $this->assertPlanGrantMatchesSelection($coupon, $plan);
            }
        }

        $alreadyUsed = PlatformCouponRedemption::query()
            ->where('platform_coupon_id', $coupon->id)
            ->where('client_id', $client->id)
            ->exists();

        if ($alreadyUsed) {
            throw new InvalidArgumentException(__('fields.subscription_coupon_already_used'));
        }

        return $coupon;
    }

    /**
     * @param  array{
     *     billing_period: string,
     *     monthly_price: float,
     *     months: int,
     *     discount_months: int,
     *     subtotal_ex_tax: float,
     *     tax_percent: float,
     *     tax_amount: float,
     *     total_inc_tax: float,
     *     is_free: bool,
     *     currency: string
     * }  $quote
     * @return array<string, mixed>
     */
    public function applyToQuote(array $quote, PlatformCoupon $coupon, Plan $plan): array
    {
        if ($coupon->isPlanGrant()) {
            return $this->applyPlanGrantToQuote($quote, $coupon, $plan);
        }

        $decimals = currency_decimals();
        $before = round((float) $quote['subtotal_ex_tax'], $decimals);
        $discount = $this->calculateDiscount($before, $coupon, $decimals);
        $subtotal = max(0, round($before - $discount, $decimals));
        $taxPercent = (float) $quote['tax_percent'];
        $taxAmount = round(
            MathService::instance()->getTax($subtotal, $taxPercent, false),
            $decimals
        );
        $total = round($subtotal + $taxAmount, $decimals);

        return array_merge($quote, [
            'subtotal_before_discount' => $before,
            'discount_amount' => $discount,
            'subtotal_ex_tax' => $subtotal,
            'tax_amount' => $taxAmount,
            'total_inc_tax' => $total,
            'is_free' => $total <= 0.0,
            'coupon_code' => $coupon->code,
            'coupon_id' => $coupon->id,
            'coupon_granted_months' => null,
        ]);
    }

    public function calculateDiscount(float $subtotalExTax, PlatformCoupon $coupon, ?int $decimals = null): float
    {
        $decimals ??= currency_decimals();
        $value = max(0, (float) $coupon->value);

        if ($coupon->isPercent()) {
            $percent = min(100, $value);

            return round($subtotalExTax * ($percent / 100), $decimals);
        }

        if ($coupon->isFixed()) {
            return round(min($subtotalExTax, $value), $decimals);
        }

        return 0.0;
    }

    protected function applyPlanGrantToQuote(array $quote, PlatformCoupon $coupon, Plan $plan): array
    {
        $this->assertPlanGrantConfigured($coupon);
        $this->assertPlanGrantMatchesSelection($coupon, $plan);

        $pricing = SubscriptionPricingService::instance();
        $selectedPeriod = $pricing->normalizeBillingPeriod($quote['billing_period'] ?? null);
        $couponPeriod = $coupon->grantBillingPeriod();

        if ($selectedPeriod !== $couponPeriod) {
            throw new InvalidArgumentException(__('fields.subscription_coupon_wrong_billing_period', [
                'period' => $couponPeriod === SubscriptionPricingService::BILLING_YEARLY
                    ? __('fields.yearly')
                    : __('fields.monthly'),
            ]));
        }

        $decimals = currency_decimals();
        $months = $coupon->grantedMonths();
        $listQuote = $pricing->quote($plan, $couponPeriod);
        $before = round((float) $listQuote['subtotal_ex_tax'], $decimals);
        $taxPercent = (float) $listQuote['tax_percent'];

        return array_merge($quote, [
            'billing_period' => $couponPeriod,
            'monthly_price' => (float) $listQuote['monthly_price'],
            'months' => $months,
            'discount_months' => 0,
            'subtotal_before_discount' => $before,
            'discount_amount' => $before,
            'subtotal_ex_tax' => 0.0,
            'tax_percent' => $taxPercent,
            'tax_amount' => 0.0,
            'total_inc_tax' => 0.0,
            'is_free' => true,
            'currency' => $listQuote['currency'],
            'coupon_code' => $coupon->code,
            'coupon_id' => $coupon->id,
            'coupon_granted_months' => $months,
        ]);
    }

    protected function assertPlanGrantConfigured(PlatformCoupon $coupon): void
    {
        if (! $coupon->isPlanGrant()) {
            return;
        }

        $period = $coupon->grant_billing_period;
        $validPeriod = in_array($period, [
            SubscriptionPricingService::BILLING_MONTHLY,
            SubscriptionPricingService::BILLING_YEARLY,
        ], true);

        if (
            ! $coupon->plan_id
            || ! $validPeriod
            || $coupon->grantedMonths() < 1
            || $coupon->grantedMonths() > self::MAX_PLAN_GRANT_MONTHS
        ) {
            throw new InvalidArgumentException(__('fields.subscription_coupon_invalid'));
        }
    }

    protected function assertPlanGrantMatchesSelection(PlatformCoupon $coupon, Plan $plan): void
    {
        if ((int) $coupon->plan_id !== (int) $plan->id) {
            throw new InvalidArgumentException(__('fields.subscription_coupon_wrong_plan'));
        }
    }
}