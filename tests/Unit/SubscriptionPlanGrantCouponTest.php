<?php

namespace Tests\Unit;

use App\Models\PlatformCoupon;
use App\Models\Plan;
use App\Services\SubscriptionCouponService;
use App\Services\SubscriptionPricingService;
use Tests\TestCase;

class SubscriptionPlanGrantCouponTest extends TestCase
{
    public function test_plan_grant_zeros_quote_for_matching_plan(): void
    {
        $plan = new Plan(['id' => 5, 'price' => 99, 'active' => true]);
        $other = new Plan(['id' => 9, 'price' => 50, 'active' => true]);

        $coupon = new PlatformCoupon([
            'type' => PlatformCoupon::TYPE_PLAN_GRANT,
            'plan_id' => 5,
            'grant_billing_period' => SubscriptionPricingService::BILLING_MONTHLY,
            'granted_months' => 2,
            'code' => 'GRANT2',
            'active' => true,
        ]);

        $quote = SubscriptionPricingService::instance()->quote($plan, SubscriptionPricingService::BILLING_MONTHLY);
        $service = SubscriptionCouponService::instance();

        $adjusted = $service->applyToQuote($quote, $coupon, $plan);

        $this->assertTrue($adjusted['is_free']);
        $this->assertSame(0.0, (float) $adjusted['total_inc_tax']);
        $this->assertSame(2, (int) $adjusted['coupon_granted_months']);
        $this->assertSame(2, (int) $adjusted['months']);

        $this->expectException(\InvalidArgumentException::class);
        $service->applyToQuote($quote, $coupon, $other);
    }

    public function test_plan_grant_rejects_wrong_billing_period(): void
    {
        $plan = new Plan(['id' => 5, 'price' => 99, 'active' => true]);

        $coupon = new PlatformCoupon([
            'type' => PlatformCoupon::TYPE_PLAN_GRANT,
            'plan_id' => 5,
            'grant_billing_period' => SubscriptionPricingService::BILLING_YEARLY,
            'granted_months' => 6,
            'code' => 'GRANTY',
            'active' => true,
        ]);

        $quote = SubscriptionPricingService::instance()->quote($plan, SubscriptionPricingService::BILLING_MONTHLY);
        $service = SubscriptionCouponService::instance();

        $this->expectException(\InvalidArgumentException::class);
        $service->applyToQuote($quote, $coupon, $plan);
    }
}