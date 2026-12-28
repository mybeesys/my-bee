<?php

namespace App\Livewire;

use App\Filament\Tenant\Pages\Subscription as SubscriptionPage;
use App\Models\Client;
use App\Models\HyperPayPayment;
use App\Models\Plan;
use App\Models\PlatformCoupon;
use App\Models\Subscription;
use App\Models\SubscriptionRenewalRequest;
use App\Models\User;
use App\Services\HyperPay\HyperPayCheckoutService;
use App\Services\HyperPay\HyperPayConfig;
use App\Services\RoleService;
use App\Services\SubscriptionCouponService;
use App\Services\SubscriptionPricingService;
use App\Services\SubscriptionRenewalRequestService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Component;
use RuntimeException;

use function Filament\Support\is_app_url;

class ManageSubscription extends Component
{
    public bool $onboarding = false;

    public bool $registrationFlow = false;

    public ?int $selectedPlanId = null;

    public string $billingPeriod = SubscriptionPricingService::BILLING_MONTHLY;

    public bool $showConfirmModal = false;

    public bool $showRegistrationPayModal = false;

    public int $historyVisibleCount = 2;

    public string $couponCode = '';

    public ?int $appliedCouponId = null;

    public string $paymentMethod = 'card';

    public string $billingGivenName = '';

    public string $billingSurname = '';

    public string $billingEmail = '';

    public string $billingStreet1 = '';

    public string $billingCity = '';

    public string $billingState = '';

    public string $billingCountry = 'SA';

    public string $billingPostcode = '';

    public function mount(bool $onboarding = false, bool $registrationFlow = false): void
    {
        $this->onboarding = $onboarding;
        $this->registrationFlow = $registrationFlow;

        $subscription = null;

        if (! $this->registrationFlow) {
            try {
                $subscription = get_subscription();
            } catch (\Throwable) {
                $subscription = null;
            }
        }

        if ($this->registrationFlow) {
            $selection = registration_plan_selection();
            $returningFromRegistration = request()->query('from') === 'registration';

            if ($selection) {
                $this->selectedPlanId = $selection['plan_id'];

                if ($returningFromRegistration) {
                    $this->billingPeriod = SubscriptionPricingService::instance()
                        ->normalizeBillingPeriod($selection['billing_period']);
                }
            }

            if (! $returningFromRegistration || ! $selection) {
                $this->billingPeriod = SubscriptionPricingService::BILLING_YEARLY;
            }
        } else {
            $this->selectedPlanId = $subscription?->plan_id;
            $this->billingPeriod = SubscriptionPricingService::instance()
                ->normalizeBillingPeriod($subscription?->billing_period);
        }

        if ($this->selectedPlanId === null) {
            $defaultPlan = Plan::query()
                ->where('active', true)
                ->where('code', Plan::CODE_FREE)
                ->first()
                ?? Plan::query()->where('active', true)->orderBy('sort_order')->orderBy('price')->first();

            $this->selectedPlanId = $defaultPlan?->id;
        }

        if (session()->pull('subscription_updated')) {
            fns()->sendSuccess(__('fields.subscription_updated'));
        }

        if (session()->pull('subscription_request_sent')) {
            fns()->sendSuccess(__('fields.subscription_request_sent'));
        }

        $this->fillBillingFromClient();

        if ($pending = session()->pull('hyperpay.pending_registration')) {
            $this->selectedPlanId = (int) ($pending['plan_id'] ?? $this->selectedPlanId);
            $this->billingPeriod = SubscriptionPricingService::instance()
                ->normalizeBillingPeriod($pending['billing_period'] ?? $this->billingPeriod);
            $this->paymentMethod = 'card';
            $this->showConfirmModal = true;
        }

        $this->paymentMethod = 'card';
    }

    public function updatedBillingPeriod(string $value): void
    {
        $this->billingPeriod = SubscriptionPricingService::instance()->normalizeBillingPeriod($value);
        $this->showConfirmModal = false;
        $this->clearAppliedCoupon(false);
    }

    public function updatedSelectedPlanId(): void
    {
        $this->showConfirmModal = false;
        $this->clearAppliedCoupon(false);
    }

    public function getHasActiveCouponsProperty(): bool
    {
        return SubscriptionCouponService::instance()->hasActiveCoupons();
    }

    public function applyCoupon(): void
    {
        $client = get_client();

        if (! $client || ! $this->hasActiveCoupons) {
            return;
        }

        try {
            $coupon = SubscriptionCouponService::instance()->findUsable($this->couponCode, $client);

            if ($coupon->isPlanGrant()) {
                $this->selectedPlanId = (int) $coupon->plan_id;
                $this->billingPeriod = $coupon->grantBillingPeriod();

                if (! Plan::query()->whereKey($this->selectedPlanId)->exists()) {
                    throw new \InvalidArgumentException(__('fields.subscription_coupon_invalid'));
                }
            } elseif (! Plan::query()->whereKey($this->selectedPlanId)->exists()) {
                fns()->sendWarning(__('fields.subscription_select_plan_first'));

                return;
            }

            $this->appliedCouponId = $coupon->id;
            $this->couponCode = $coupon->code;
            fns()->sendSuccess(__('fields.subscription_coupon_applied'));
        } catch (\InvalidArgumentException $e) {
            $this->clearAppliedCoupon(false);
            fns()->sendWarning($e->getMessage());
        }
    }

    public function clearAppliedCoupon(bool $notify = true): void
    {
        $hadCoupon = filled($this->appliedCouponId) || filled($this->couponCode);
        $this->appliedCouponId = null;
        $this->couponCode = '';

        if ($notify && $hadCoupon) {
            fns()->sendSuccess(__('fields.subscription_coupon_cleared'));
        }
    }

    public function getCurrentSubscriptionProperty(): ?Subscription
    {
        if ($this->registrationFlow) {
            return null;
        }

        try {
            return get_subscription();
        } catch (\Throwable) {
            return null;
        }
    }

    public function getCurrentPlanProperty(): ?Plan
    {
        $subscription = $this->currentSubscription;

        return $subscription?->plan;
    }

    public function getShowSubscriptionHistoryProperty(): bool
    {
        if ($this->registrationFlow || $this->onboarding) {
            return false;
        }

        return $this->subscriptionHistory->isNotEmpty();
    }

    public function loadMoreSubscriptionHistory(): void
    {
        $total = $this->subscriptionHistory->count();

        if ($this->historyVisibleCount >= $total) {
            return;
        }

        $this->historyVisibleCount = min($this->historyVisibleCount + 3, $total);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function getVisibleSubscriptionHistoryProperty(): Collection
    {
        return $this->subscriptionHistory->take($this->historyVisibleCount)->values();
    }

    public function getRemainingSubscriptionHistoryCountProperty(): int
    {
        return max(0, $this->subscriptionHistory->count() - $this->historyVisibleCount);
    }

    public function getNextSubscriptionHistoryChunkCountProperty(): int
    {
        return min(3, $this->remainingSubscriptionHistoryCount);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function getSubscriptionHistoryProperty(): Collection
    {
        if ($this->registrationFlow || $this->onboarding) {
            return collect();
        }

        $client = get_client();

        if (! $client) {
            return collect();
        }

        $subscriptions = $client->subscriptions()
            ->with(['plan', 'platformCoupon'])
            ->orderByDesc('created_at')
            ->get();

        if ($subscriptions->isEmpty()) {
            return collect();
        }

        $pricing = SubscriptionPricingService::instance();
        $currentId = $this->currentSubscription?->id;

        return $subscriptions->values()->map(function (Subscription $subscription, int $index) use ($subscriptions, $pricing, $currentId) {
            $newer = $index > 0 ? $subscriptions[$index - 1] : null;
            $older = $subscriptions[$index + 1] ?? null;
            $plan = $subscription->plan;
            $period = $pricing->normalizeBillingPeriod($subscription->billing_period);
            $isCurrent = (int) $subscription->id === (int) $currentId;
            $currency = main_currency_iso_code();
            $total = (float) ($subscription->price ?? 0);
            $priceExTax = (float) ($subscription->price_ex_tax ?? 0);
            $taxAmount = (float) ($subscription->tax_amount ?? 0);
            $taxPercent = (float) ($subscription->tax_percent ?? $pricing->vatPercent());
            $discountAmount = (float) ($subscription->discount_amount ?? 0);
            $isFree = $subscription->isFree();
            $hasAdminDiscount = $subscription->hasAdminDiscount();
            $adminDiscountPercent = (float) ($subscription->admin_discount_percent ?? 0);
            $adminDiscountAmount = (float) ($subscription->admin_discount_amount ?? 0);
            $originalTotal = $subscription->original_price !== null
                ? (float) $subscription->original_price
                : null;

            $changeDirection = null;

            if ($older) {
                $olderTotal = (float) ($older->price ?? 0);

                if ($total > $olderTotal) {
                    $changeDirection = 'upgrade';
                } elseif ($total < $olderTotal) {
                    $changeDirection = 'downgrade';
                } else {
                    $changeDirection = 'lateral';
                }
            }

            return [
                'id' => $subscription->id,
                'is_current' => $isCurrent,
                'status_label' => $isCurrent
                    ? __('fields.subscription_history_status_current')
                    : __('fields.subscription_history_status_past'),
                'change_direction' => $changeDirection,
                'change_label' => match ($changeDirection) {
                    'upgrade' => __('fields.subscription_confirm_upgrade_badge'),
                    'downgrade' => __('fields.subscription_confirm_downgrade_badge'),
                    'lateral' => __('fields.subscription_confirm_lateral_badge'),
                    default => null,
                },
                'tier' => $plan ? $this->planTier($plan) : 'business',
                'tier_label' => $plan ? $this->planTierLabel($plan) : '',
                'plan_name' => $plan?->name ?? '—',
                'billing_label' => $period === SubscriptionPricingService::BILLING_YEARLY
                    ? __('fields.yearly')
                    : __('fields.monthly'),
                'started_at' => $subscription->start_date,
                'ended_at' => $newer?->start_date,
                'period_label' => $this->subscriptionHistoryPeriodLabel($subscription->start_date, $newer?->start_date, $isCurrent),
                'invoice_no' => $subscription->invoice_no,
                'invoice_url' => $isFree ? null : $subscription->url,
                'is_free' => $isFree,
                'coupon_code' => $subscription->coupon_code,
                'discount_amount' => $discountAmount,
                'price_ex_tax' => $priceExTax,
                'tax_amount' => $taxAmount,
                'tax_percent' => $taxPercent,
                'total' => $total,
                'currency' => $currency,
                'total_formatted' => $isFree
                    ? __('fields.free')
                    : $pricing->formatMoney($total, $currency),
                'price_ex_tax_formatted' => $pricing->formatMoney($priceExTax, $currency),
                'tax_amount_formatted' => $pricing->formatMoney($taxAmount, $currency),
                'discount_amount_formatted' => $discountAmount > 0
                    ? $pricing->formatMoney($discountAmount, $currency)
                    : null,
                'has_admin_discount' => $hasAdminDiscount,
                'admin_discount_percent' => $adminDiscountPercent,
                'admin_discount_percent_label' => $hasAdminDiscount
                    ? rtrim(rtrim(number_format($adminDiscountPercent, 2, '.', ''), '0'), '.')
                    : null,
                'admin_discount_amount' => $adminDiscountAmount,
                'admin_discount_amount_formatted' => $hasAdminDiscount
                    ? $pricing->formatMoney($adminDiscountAmount, $currency)
                    : null,
                'admin_discount_note' => $hasAdminDiscount
                    ? ($subscription->admin_discount_note ?: null)
                    : null,
                'original_total' => $originalTotal,
                'original_total_formatted' => $originalTotal !== null
                    ? $pricing->formatMoney($originalTotal, $currency)
                    : null,
            ];
        });
    }

    public function subscriptionHistoryPeriodLabel(?Carbon $startedAt, ?Carbon $endedAt, bool $isCurrent): string
    {
        $start = $startedAt ? Carbon::parse($startedAt)->format('d/m/Y') : '—';

        if ($isCurrent) {
            return __('fields.subscription_history_period_current', ['start' => $start]);
        }

        $end = $endedAt ? Carbon::parse($endedAt)->format('d/m/Y') : '—';

        return __('fields.subscription_history_period_range', [
            'start' => $start,
            'end' => $end,
        ]);
    }

    /** @return Collection<int, Plan> */
    public function getPlansProperty(): Collection
    {
        return Plan::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get();
    }

    public function openConfirmModal(): void
    {
        $plan = Plan::query()->find($this->selectedPlanId);

        if (! $plan) {
            return;
        }

        $this->paymentMethod = 'card';

        if ($this->registrationFlow) {
            $this->continueRegistration();

            return;
        }

        if ($this->onboarding && ! $this->currentSubscription && ! $this->clientPaysWithCard()) {
            $this->updateSubscription();

            return;
        }

        if (
            $this->isCurrentSelection($plan)
            && ! $this->clientPaysWithCard()
        ) {
            fns()->sendWarning(__('fields.subscription_already_on_plan'));

            return;
        }

        $this->showConfirmModal = true;
    }

    public function closeConfirmModal(): void
    {
        $this->showConfirmModal = false;
    }

    public function confirmUpdateSubscription(): void
    {
        $this->showConfirmModal = false;

        if ($this->clientPaysWithCard()) {
            $this->startCardCheckout();

            return;
        }

        $plan = Plan::query()->find($this->selectedPlanId);
        $quote = $plan ? $this->planQuote($plan) : null;

        if ($plan && (float) ($quote['total_inc_tax'] ?? 0) > 0) {
            fns()->sendDanger(__('fields.hyperpay_not_configured'));
            $this->showConfirmModal = true;

            return;
        }

        $this->updateSubscription();
    }

    public function getHyperPayConfiguredProperty(): bool
    {
        return HyperPayConfig::instance()->isConfigured();
    }

    public function clientPaysWithCard(): bool
    {
        if ($this->registrationFlow) {
            return false;
        }

        if (! HyperPayConfig::instance()->isConfigured()) {
            return false;
        }

        $plan = Plan::query()->find($this->selectedPlanId);

        if (! $plan) {
            return false;
        }

        $quote = $this->planQuote($plan);

        return (float) ($quote['total_inc_tax'] ?? 0) > 0;
    }

    public function getCardPaymentAvailableProperty(): bool
    {
        return $this->clientPaysWithCard();
    }

    public function getRegistrationRequiresPaymentProperty(): bool
    {
        if (! $this->registrationFlow) {
            return false;
        }

        $plan = Plan::query()->find($this->selectedPlanId);

        if (! $plan) {
            return false;
        }

        $quote = $this->planQuote($plan);

        return ! empty($quote['total_inc_tax']) && (float) $quote['total_inc_tax'] > 0;
    }

    /** @return array<int, string> */
    public function getPaymentBrandsProperty(): array
    {
        return preg_split('/\s+/', HyperPayConfig::instance()->brands()) ?: ['MADA', 'VISA', 'MASTER'];
    }

    public function getAllowManualRequestProperty(): bool
    {
        return HyperPayConfig::instance()->allowManualRequest();
    }

    /** @return array<string, string> */
    public function getBillingCountryOptionsProperty(): array
    {
        return [
            'SA' => __('fields.country_sa'),
            'AE' => __('fields.country_ae'),
            'KW' => __('fields.country_kw'),
            'BH' => __('fields.country_bh'),
            'OM' => __('fields.country_om'),
            'QA' => __('fields.country_qa'),
            'JO' => __('fields.country_jo'),
            'EG' => __('fields.country_eg'),
        ];
    }

    public function startCardCheckout(): void
    {
        $plan = Plan::query()->find($this->selectedPlanId);

        if (! $plan) {
            return;
        }

        $client = get_client();

        if (! $client) {
            return;
        }

        $coupon = $this->resolveSelectedCoupon($client);

        if ($this->appliedCouponId && $coupon === null) {
            return;
        }

        try {
            $payment = HyperPayCheckoutService::instance()->start(
                $client,
                $plan,
                $this->billingPeriod,
                HyperPayCheckoutService::placeholderBilling(),
                $coupon,
                Filament::getTenant(),
                HyperPayPayment::SOURCE_SUBSCRIPTION,
            );
        } catch (\InvalidArgumentException $e) {
            fns()->sendWarning($e->getMessage());
            $this->showConfirmModal = true;

            return;
        } catch (RuntimeException $e) {
            fns()->sendDanger(__('fields.hyperpay_checkout_failed'), $e->getMessage());
            $this->showConfirmModal = true;

            return;
        }

        $this->redirect(route('filament.tenant.hyperpay.checkout', [
            'uid' => $payment->uid,
        ]), navigate: false);
    }

    protected function fillBillingFromClient(): void
    {
        if ($this->registrationFlow) {
            return;
        }

        try {
            $client = get_client();
        } catch (\Throwable) {
            return;
        }

        if (! $client) {
            return;
        }

        $billing = HyperPayCheckoutService::instance()->billingFromClient($client);

        $this->billingGivenName = $billing['given_name'];
        $this->billingSurname = $billing['surname'];
        $this->billingEmail = $billing['email'];
        $this->billingStreet1 = $billing['street1'];
        $this->billingCity = $billing['city'];
        $this->billingState = $billing['state'];
        $this->billingCountry = $billing['country'] ?: 'SA';
        $this->billingPostcode = $billing['postcode'];
    }

    protected function resolveSelectedCoupon($client, ?Plan $plan = null): ?PlatformCoupon
    {
        if (! $this->appliedCouponId) {
            return null;
        }

        $plan ??= Plan::query()->find($this->selectedPlanId);

        try {
            $couponModel = PlatformCoupon::query()->find($this->appliedCouponId);

            return $couponModel
                ? SubscriptionCouponService::instance()->findUsable($couponModel->code, $client, $plan)
                : null;
        } catch (\InvalidArgumentException $e) {
            $this->clearAppliedCoupon(false);
            fns()->sendWarning($e->getMessage());

            return null;
        }
    }

    public function shouldSubmitRenewalRequest(): bool
    {
        return false;
    }

    public function getPendingRenewalRequestProperty(): ?SubscriptionRenewalRequest
    {
        if ($this->registrationFlow || $this->onboarding) {
            return null;
        }

        $client = get_client();

        if (! $client) {
            return null;
        }

        return SubscriptionRenewalRequestService::instance()->pendingForClient($client);
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    public function getRenewalRequestHistoryProperty(): \Illuminate\Support\Collection
    {
        if ($this->registrationFlow || $this->onboarding) {
            return collect();
        }

        $client = get_client();

        if (! $client) {
            return collect();
        }

        $pricing = SubscriptionPricingService::instance();
        $currency = main_currency_iso_code();

        return $client->subscriptionRenewalRequests()
            ->with(['plan', 'currentPlan'])
            ->orderByDesc('created_at')
            ->limit(12)
            ->get()
            ->map(function (SubscriptionRenewalRequest $request) use ($pricing, $currency) {
                $period = $pricing->normalizeBillingPeriod($request->billing_period);
                $total = $request->quoted_total;

                return [
                    'id' => $request->id,
                    'status' => $request->status,
                    'status_label' => $request->statusLabel(),
                    'plan_name' => $request->plan?->name ?? '—',
                    'current_plan_name' => $request->currentPlan?->name,
                    'billing_label' => $period === SubscriptionPricingService::BILLING_YEARLY
                        ? __('fields.yearly')
                        : __('fields.monthly'),
                    'total_formatted' => $total === null
                        ? '—'
                        : $pricing->formatMoney((float) $total, $currency),
                    'coupon_code' => $request->coupon_code,
                    'cancellation_reason' => $request->isCancelled() ? $request->cancellation_reason : null,
                    'created_at' => $request->created_at?->format('d/m/Y H:i'),
                    'decided_at' => $request->isActive()
                        ? $request->approved_at?->format('d/m/Y H:i')
                        : $request->cancelled_at?->format('d/m/Y H:i'),
                ];
            });
    }

    public function submitRenewalRequest(): void
    {
        $plan = Plan::query()->find($this->selectedPlanId);

        if (! $plan) {
            return;
        }

        $client = get_client();

        if (! $client) {
            return;
        }

        if ($this->pendingRenewalRequest) {
            fns()->sendWarning(__('fields.subscription_request_already_pending'));

            return;
        }

        $coupon = null;

        if ($this->appliedCouponId) {
            try {
                $couponModel = PlatformCoupon::query()->find($this->appliedCouponId);
                $coupon = $couponModel
                    ? SubscriptionCouponService::instance()->findUsable($couponModel->code, $client, $plan)
                    : null;
            } catch (\InvalidArgumentException $e) {
                $this->clearAppliedCoupon(false);
                fns()->sendWarning($e->getMessage());

                return;
            }
        }

        try {
            SubscriptionRenewalRequestService::instance()->submit(
                $client,
                $plan,
                $this->billingPeriod,
                $coupon,
            );
        } catch (\InvalidArgumentException $e) {
            fns()->sendWarning($e->getMessage());

            return;
        }

        session()->flash('subscription_request_sent', true);

        $this->redirect(SubscriptionPage::getUrl(), navigate: false);
    }

    public function continueRegistration(): void
    {
        $plan = Plan::query()->find($this->selectedPlanId);

        if (! $plan) {
            return;
        }

        store_registration_plan_selection($plan->id, $this->billingPeriod);

        if (! $this->registrationRequiresPayment) {
            $this->showRegistrationPayModal = false;
            $redirectUrl = filament()->getTenantRegistrationUrl();
            $this->redirect($redirectUrl, navigate: FilamentView::hasSpaMode() && is_app_url($redirectUrl));

            return;
        }

        $this->showRegistrationPayModal = true;
    }

    public function closeRegistrationPayModal(): void
    {
        $this->showRegistrationPayModal = false;
    }

    public function startRegistrationCheckout(): void
    {
        $plan = Plan::query()->find($this->selectedPlanId);

        if (! $plan) {
            return;
        }

        store_registration_plan_selection($plan->id, $this->billingPeriod);

        $client = $this->ensureRegistrationClient($plan);

        if (! $client) {
            return;
        }

        try {
            $payment = HyperPayCheckoutService::instance()->start(
                $client,
                $plan,
                $this->billingPeriod,
                HyperPayCheckoutService::placeholderBilling(),
                null,
                Filament::getTenant(),
                HyperPayPayment::SOURCE_REGISTRATION,
            );
        } catch (\InvalidArgumentException $exception) {
            fns()->sendWarning($exception->getMessage());
            $this->showRegistrationPayModal = true;

            return;
        } catch (RuntimeException $exception) {
            fns()->sendDanger(__('fields.hyperpay_checkout_failed'), $exception->getMessage());
            $this->showRegistrationPayModal = true;

            return;
        }

        $this->redirect(route('filament.tenant.hyperpay.checkout', [
            'uid' => $payment->uid,
        ]), navigate: false);
    }

    protected function ensureRegistrationClient(Plan $plan): ?Client
    {
        if (Filament::auth()->check()) {
            $client = get_client();

            if ($client) {
                $client->forceFill([
                    'pending_plan_id' => $plan->id,
                    'pending_billing_period' => $this->billingPeriod,
                ])->save();
            }

            return $client;
        }

        $billing = HyperPayCheckoutService::placeholderBilling();

        try {
            $phone = $this->uniqueRegistrationPhone();
            $user = User::query()->create([
                'first_name' => $billing['given_name'],
                'second_name' => $billing['surname'],
                'phone' => $phone,
                'email' => $billing['email'],
                'password' => Hash::make(Str::password(20)),
            ]);

            (new RoleService())->assignRole($user, User::ROLE_CLIENT);

            $client = Client::query()->create([
                'name' => trim($billing['given_name'].' '.$billing['surname']),
                'phone' => $phone,
                'email' => $billing['email'],
                'user_id' => $user->id,
            ]);

            Filament::auth()->login($user);
            session()->regenerate();
            store_registration_plan_selection($plan->id, $this->billingPeriod);

            $client->forceFill([
                'pending_plan_id' => $plan->id,
                'pending_billing_period' => $this->billingPeriod,
            ])->save();

            return $client->fresh();
        } catch (\Throwable $exception) {
            report($exception);
            fns()->sendDanger(__('fields.join_activity_failed_title'), __('fields.join_activity_failed_body'));

            return null;
        }
    }

    protected function uniqueRegistrationPhone(): string
    {
        do {
            $phone = '9665'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (
            User::query()->where('phone', $phone)->exists()
            || Client::query()->where('phone', $phone)->exists()
        );

        return $phone;
    }

    public function updateSubscription(): void
    {
        $plan = Plan::query()->find($this->selectedPlanId);

        if (! $plan) {
            return;
        }

        $client = get_client();

        if (! $client) {
            return;
        }

        if ($this->currentSubscription?->plan_id === $plan->id
            && SubscriptionPricingService::instance()->normalizeBillingPeriod($this->currentSubscription->billing_period) === $this->billingPeriod
        ) {
            fns()->sendWarning(__('fields.subscription_already_on_plan'));

            return;
        }

        $coupon = null;

        if ($this->appliedCouponId) {
            try {
                $couponModel = PlatformCoupon::query()->find($this->appliedCouponId);
                $coupon = $couponModel
                    ? SubscriptionCouponService::instance()->findUsable($couponModel->code, $client, $plan)
                    : null;
            } catch (\InvalidArgumentException $e) {
                $this->clearAppliedCoupon(false);
                fns()->sendWarning($e->getMessage());

                return;
            }
        }

        Subscription::subscribe($plan, $client, $this->billingPeriod, $coupon);

        if ($this->onboarding) {
            session()->flash('subscription_updated', true);
            $this->redirect(Filament::getUrl(), navigate: false);

            return;
        }

        session()->flash('subscription_updated', true);

        $this->redirect(SubscriptionPage::getUrl(), navigate: false);
    }

    public function planSpanLabel(Plan $plan): string
    {
        if ($plan->span === Plan::SPAN_ONE_TIME) {
            return __('fields.one_time_subscription');
        }

        return match ($this->billingPeriod) {
            SubscriptionPricingService::BILLING_YEARLY => __('fields.yearly'),
            default => __('fields.monthly'),
        };
    }

    public function planPriceSuffix(Plan $plan): string
    {
        if ((float) $plan->price === 0.0) {
            if ($plan->restrict_account_after_days > 0) {
                return __('fields.subscription_trial_days_suffix', ['days' => $plan->restrict_account_after_days]);
            }

            return __('fields.subscription_forever_free');
        }

        if ($plan->span === Plan::SPAN_ONE_TIME) {
            return '';
        }

        return match ($this->billingPeriod) {
            SubscriptionPricingService::BILLING_YEARLY => __('fields.subscription_per_year'),
            default => __('fields.subscription_per_month'),
        };
    }

    public function planQuote(Plan $plan, ?string $billingPeriod = null): array
    {
        $quote = subscription_pricing($plan, $billingPeriod ?? $this->billingPeriod);

        if (! $this->appliedCouponId) {
            return $quote;
        }

        $coupon = PlatformCoupon::query()->find($this->appliedCouponId);

        if (! $coupon) {
            $this->clearAppliedCoupon(false);

            return $quote;
        }

        if ($coupon->isPlanGrant() && (int) $coupon->plan_id !== (int) $plan->id) {
            return $quote;
        }

        return SubscriptionCouponService::instance()->applyToQuote($quote, $coupon, $plan);
    }

    public function formatPlanPrice(Plan $plan, ?string $billingPeriod = null): string
    {
        $quote = $this->planQuote($plan, $billingPeriod);

        if ($quote['is_free']) {
            return __('fields.free');
        }

        return SubscriptionPricingService::instance()->formatMoney($quote['subtotal_ex_tax'], $quote['currency']);
    }

    /**
     * Marketing display for plan cards only. Invoice summary keeps real yearly totals.
     *
     * @return array{
     *     is_free: bool,
     *     show_yearly_monthly_marketing: bool,
     *     compare_amount: float|null,
     *     display_amount: float,
     *     monthly_savings: float,
     *     currency: string,
     *     suffix: string,
     * }
     */
    public function planCardDisplayPricing(Plan $plan): array
    {
        $quote = $this->planQuote($plan);

        if ($quote['is_free']) {
            return [
                'is_free' => true,
                'show_yearly_monthly_marketing' => false,
                'compare_amount' => null,
                'display_amount' => 0.0,
                'monthly_savings' => 0.0,
                'currency' => $quote['currency'],
                'suffix' => '',
            ];
        }

        if (
            $this->billingPeriod === SubscriptionPricingService::BILLING_YEARLY
            && $plan->span !== Plan::SPAN_ONE_TIME
        ) {
            $compareAmount = round((float) $quote['monthly_price'], currency_decimals());
            $displayAmount = round((float) $quote['subtotal_ex_tax'] / 12, currency_decimals());
            $monthlySavings = max(0, round($compareAmount - $displayAmount, currency_decimals()));

            return [
                'is_free' => false,
                'show_yearly_monthly_marketing' => true,
                'compare_amount' => $compareAmount,
                'display_amount' => $displayAmount,
                'monthly_savings' => $monthlySavings,
                'currency' => $quote['currency'],
                'suffix' => __('fields.subscription_per_month'),
            ];
        }

        return [
            'is_free' => false,
            'show_yearly_monthly_marketing' => false,
            'compare_amount' => null,
            'display_amount' => (float) $quote['subtotal_ex_tax'],
            'monthly_savings' => 0.0,
            'currency' => $quote['currency'],
            'suffix' => $this->planPriceSuffix($plan),
        ];
    }

    public function planTagline(Plan $plan): string
    {
        return match ($plan->code) {
            Plan::CODE_FREE => __('fields.plan_tagline_free'),
            Plan::CODE_BUSINESS => __('fields.plan_tagline_business'),
            Plan::CODE_COMPLETE => __('fields.plan_tagline_complete'),
            default => __('fields.subscription_change_plan_hint'),
        };
    }

    public function planTier(Plan $plan): string
    {
        return match ($plan->code) {
            Plan::CODE_FREE => 'free',
            Plan::CODE_BUSINESS => 'business',
            Plan::CODE_COMPLETE => 'complete',
            default => match (true) {
                (float) $plan->price === 0.0 => 'free',
                $plan->enable_store => 'complete',
                default => 'business',
            },
        };
    }

    public function planIsFeatured(Plan $plan): bool
    {
        return plan_is_featured($plan);
    }

    public function planUserCount(Plan $plan): int
    {
        return plan_user_limit($plan);
    }

    public function planTierLabel(Plan $plan): string
    {
        return match ($this->planTier($plan)) {
            'free' => __('fields.plan_tier_starter'),
            'business' => __('fields.plan_tier_growth'),
            'complete' => __('fields.plan_tier_premium'),
            default => '',
        };
    }

    /**
     * @return array{
     *     groups: array<int, array{
     *         label: string,
     *         compact: bool,
     *         status?: string,
     *         display?: string,
     *         modules?: array<int, string>,
     *         items?: array<int, array{label: string, status: string, display: string}>
     *     }>,
     *     extras: array<int, array{label: string, status: string, display: string}>
     * }
     */
    public function planFeatureGroups(Plan $plan): array
    {
        $groups = [];

        $salesItems = array_values(array_filter([
            $this->makeLimitFeature(__('fields.sales_invoices'), $plan->max_allowed_sales_invoices),
            $this->makeLimitFeature(__('fields.sales_returns'), $plan->max_allowed_sales_invoices),
            $this->makeLimitFeature(__('fields.price_offers'), $plan->max_allowed_price_offers),
        ]));

        if ($group = $this->buildFeatureGroup(__('fields.nav_group_sales'), $salesItems)) {
            $groups[] = $group;
        }

        $purchaseItems = array_values(array_filter([
            $this->makeLimitFeature(__('fields.purchases_invoices'), $plan->max_allowed_purchase_invoices),
            $this->makeLimitFeature(__('fields.purchases_returns'), $plan->max_allowed_purchase_invoices),
            $this->makeLimitFeature(__('fields.supply_orders'), $plan->max_allowed_supply_orders),
        ]));

        if ($group = $this->buildFeatureGroup(__('fields.nav_group_purchases'), $purchaseItems)) {
            $groups[] = $group;
        }

        $expenseItem = $this->makeLimitFeature(__('fields.expenses'), $plan->max_allowed_expenses ?? -1);

        if ($group = $this->buildFeatureGroup(__('fields.expenses'), array_filter([$expenseItem]))) {
            $groups[] = $group;
        }

        if ($plan->enable_store) {
            $storeItems = array_values(array_filter([
                $this->makeIncludedFeature(__('fields.plan_feature_online_store')),
                $this->makeLimitFeature(__('fields.orders'), $plan->max_allowed_orders),
            ]));

            if ($group = $this->buildFeatureGroup(__('fields.nav_group_online_store'), $storeItems)) {
                $groups[] = $group;
            }
        }

        if ($plan->enable_mobile_app) {
            $mobileItems = array_values(array_filter([
                $this->makeIncludedFeature(__('fields.plan_feature_mobile_app')),
            ]));

            if ($group = $this->buildFeatureGroup(__('fields.plan_feature_mobile_app'), $mobileItems)) {
                $groups[] = $group;
            }
        }

        $extras = [];

        if ($plan->restrict_account_after_days > 0 && (float) $plan->price === 0.0) {
            $extras[] = [
                'label' => __('fields.plan_feature_trial_period'),
                'status' => 'included',
                'display' => __('fields.subscription_trial_days_label', ['days' => $plan->restrict_account_after_days]),
            ];
        }

        $extras[] = [
            'label' => __('fields.plan_feature_full_erp'),
            'status' => 'included',
            'display' => __('fields.included'),
        ];

        $extras[] = [
            'label' => __('fields.plan_feature_users_label'),
            'status' => 'limited',
            'display' => $this->formatUserCount($plan),
        ];

        return [
            'groups' => $groups,
            'extras' => $extras,
        ];
    }

    /**
     * @param  array<int, array{label: string, status: string, display: string}>  $items
     * @return array{
     *     label: string,
     *     compact: bool,
     *     status?: string,
     *     display?: string,
     *     modules?: array<int, string>,
     *     items?: array<int, array{label: string, status: string, display: string}>
     * }|null
     */
    protected function buildFeatureGroup(string $groupLabel, array $items): ?array
    {
        $items = array_values($items);

        if ($items === []) {
            return null;
        }

        if ($this->shouldCompactFeatureItems($items)) {
            $modules = count($items) > 1
                ? array_column($items, 'label')
                : [];

            return [
                'label' => $groupLabel,
                'compact' => true,
                'status' => $items[0]['status'],
                'display' => $items[0]['display'],
                'modules' => $modules,
            ];
        }

        return [
            'label' => $groupLabel,
            'compact' => false,
            'items' => $items,
        ];
    }

    /** @param  array<int, array{label: string, status: string, display: string}>  $items */
    protected function shouldCompactFeatureItems(array $items): bool
    {
        if (count($items) === 1) {
            return true;
        }

        $first = $items[0];

        foreach ($items as $item) {
            if ($item['status'] !== $first['status'] || $item['display'] !== $first['display']) {
                return false;
            }
        }

        return true;
    }

    /** @return array{label: string, status: string, display: string}|null */
    protected function makeLimitFeature(string $label, ?int $limit): ?array
    {
        $status = $this->limitStatus($limit);

        if ($status === 'excluded') {
            return null;
        }

        return [
            'label' => $label,
            'status' => $status,
            'display' => $this->formatLimit($limit),
        ];
    }

    /** @return array{label: string, status: string, display: string} */
    protected function makeIncludedFeature(string $label): array
    {
        return [
            'label' => $label,
            'status' => 'included',
            'display' => __('fields.included'),
        ];
    }

    protected function formatUserCount(Plan $plan): string
    {
        return (string) plan_user_limit($plan);
    }

    /** @deprecated Use planFeatureGroups() */
    public function planFeatures(Plan $plan, ?Plan $previousPlan = null): array
    {
        unset($previousPlan);

        $sections = $this->planFeatureGroups($plan);

        return collect($sections['groups'])
            ->flatMap(function (array $group) {
                if ($group['compact'] ?? false) {
                    return [[
                        'label' => $group['label'],
                        'status' => $group['status'],
                        'display' => $group['display'],
                    ]];
                }

                return $group['items'] ?? [];
            })
            ->merge($sections['extras'])
            ->all();
    }

    /** @return array<string, mixed>|null */
    public function getPlanChangeSummaryProperty(): ?array
    {
        $currentPlan = $this->currentPlan;
        $selectedPlan = $this->plans->firstWhere('id', $this->selectedPlanId);

        if (! $selectedPlan) {
            return null;
        }

        if (! $currentPlan) {
            $summary = $this->buildPlanChangeSummary($selectedPlan, $selectedPlan);
            $summary['direction'] = 'upgrade';

            return $summary;
        }

        if ($this->isCurrentSelection($selectedPlan)) {
            if ($this->clientPaysWithCard()) {
                $summary = $this->buildPlanChangeSummary($currentPlan, $selectedPlan);
                $summary['direction'] = 'renewal';

                return $summary;
            }

            return null;
        }

        return $this->buildPlanChangeSummary($currentPlan, $selectedPlan);
    }

    public function isCurrentSelection(?Plan $plan = null): bool
    {
        $plan ??= $this->plans->firstWhere('id', $this->selectedPlanId);
        $subscription = $this->currentSubscription;

        if (! $plan || ! $subscription) {
            return false;
        }

        return (int) $subscription->plan_id === (int) $plan->id
            && SubscriptionPricingService::instance()->normalizeBillingPeriod($subscription->billing_period) === $this->billingPeriod;
    }

    /** @return array<string, mixed> */
    protected function buildPlanChangeSummary(Plan $from, Plan $to): array
    {
        $gains = [];
        $losses = [];

        foreach ($this->planLimitDefinitions() as $field => $label) {
            $comparison = $this->compareLimits($from->{$field}, $to->{$field});

            if ($comparison > 0) {
                $gains[] = $this->formatLimitChange($label, $from->{$field}, $to->{$field}, true);
            } elseif ($comparison < 0) {
                $losses[] = $this->formatLimitChange($label, $from->{$field}, $to->{$field}, false);
            }
        }

        if (! $from->enable_store && $to->enable_store) {
            $gains[] = [
                'label' => __('fields.plan_feature_online_store'),
                'detail' => __('fields.subscription_confirm_feature_included'),
            ];
        } elseif ($from->enable_store && ! $to->enable_store) {
            $losses[] = [
                'label' => __('fields.plan_feature_online_store'),
                'detail' => __('fields.subscription_confirm_feature_removed'),
            ];
        }

        if (! $from->enable_mobile_app && $to->enable_mobile_app) {
            $gains[] = [
                'label' => __('fields.plan_feature_mobile_app'),
                'detail' => __('fields.subscription_confirm_feature_included'),
            ];
        } elseif ($from->enable_mobile_app && ! $to->enable_mobile_app) {
            $losses[] = [
                'label' => __('fields.plan_feature_mobile_app'),
                'detail' => __('fields.subscription_confirm_feature_removed'),
            ];
        }

        if (! $from->enable_roles && $to->enable_roles) {
            $gains[] = [
                'label' => __('fields.plan_feature_users_label'),
                'detail' => __('fields.subscription_confirm_roles_enabled'),
            ];
        } elseif ($from->enable_roles && ! $to->enable_roles) {
            $losses[] = [
                'label' => __('fields.plan_feature_users_label'),
                'detail' => __('fields.subscription_confirm_roles_disabled'),
            ];
        }

        if ($from->max_allowed_users < $to->max_allowed_users) {
            $gains[] = [
                'label' => __('fields.plan_feature_users_label'),
                'detail' => __('fields.subscription_confirm_users_gain', [
                    'to' => max(1, $to->max_allowed_users),
                    'from' => max(1, $from->max_allowed_users),
                ]),
            ];
        } elseif ($from->max_allowed_users > $to->max_allowed_users) {
            $losses[] = [
                'label' => __('fields.plan_feature_users_label'),
                'detail' => __('fields.subscription_confirm_users_loss', [
                    'to' => max(1, $to->max_allowed_users),
                    'from' => max(1, $from->max_allowed_users),
                ]),
            ];
        }

        return [
            'direction' => $this->planChangeDirection($from, $to),
            'from' => $from,
            'to' => $to,
            'from_tier' => $this->planTier($from),
            'to_tier' => $this->planTier($to),
            'gains' => $gains,
            'losses' => $losses,
            'price_change' => $this->planPriceChangeSummary($from, $to),
        ];
    }

    /** @return array<string, string> */
    protected function planLimitDefinitions(): array
    {
        return [
            'max_allowed_sales_invoices' => __('fields.sales_invoices'),
            'max_allowed_purchase_invoices' => __('fields.purchases_invoices'),
            'max_allowed_orders' => __('fields.orders'),
            'max_allowed_price_offers' => __('fields.price_offers'),
            'max_allowed_supply_orders' => __('fields.supply_orders'),
            'max_allowed_expenses' => __('fields.expenses'),
        ];
    }

    protected function planChangeDirection(Plan $from, Plan $to): string
    {
        $pricing = SubscriptionPricingService::instance();
        $fromTotal = $pricing->quote(
            $from,
            $pricing->normalizeBillingPeriod($this->currentSubscription?->billing_period)
        )['total_inc_tax'];
        $toTotal = $pricing->quote($to, $this->billingPeriod)['total_inc_tax'];

        if ((float) $toTotal !== (float) $fromTotal) {
            return (float) $toTotal > (float) $fromTotal ? 'upgrade' : 'downgrade';
        }

        if ((int) $to->sort_order !== (int) $from->sort_order) {
            return (int) $to->sort_order > (int) $from->sort_order ? 'upgrade' : 'downgrade';
        }

        return 'lateral';
    }

    protected function compareLimits(?int $from, ?int $to): int
    {
        $score = static function (?int $value): int {
            if ($value === null || $value < 0) {
                return PHP_INT_MAX;
            }

            return $value;
        };

        $fromScore = $score($from);
        $toScore = $score($to);

        if ($toScore > $fromScore) {
            return 1;
        }

        if ($toScore < $fromScore) {
            return -1;
        }

        return 0;
    }

    /** @return array{label: string, detail: string} */
    protected function formatLimitChange(string $label, ?int $from, ?int $to, bool $isGain): array
    {
        return [
            'label' => $label,
            'detail' => $isGain
                ? __('fields.subscription_confirm_limit_gain', [
                    'to' => $this->formatLimit($to),
                    'from' => $this->formatLimit($from),
                ])
                : __('fields.subscription_confirm_limit_loss', [
                    'to' => $this->formatLimit($to),
                    'from' => $this->formatLimit($from),
                ]),
        ];
    }

    /** @return array{label: string, value: string}|null */
    protected function planPriceChangeSummary(Plan $from, Plan $to): ?array
    {
        $pricing = SubscriptionPricingService::instance();
        $toQuote = $pricing->quote($to, $this->billingPeriod);
        $fromPeriod = $pricing->normalizeBillingPeriod($this->currentSubscription?->billing_period);
        $fromQuote = $pricing->quote($from, $fromPeriod);
        $suffix = $this->planPriceSuffix($to);

        if ($toQuote['is_free']) {
            return [
                'label' => __('fields.subscription_confirm_price_free'),
                'value' => __('fields.free'),
            ];
        }

        $formattedPrice = $pricing->formatMoney($toQuote['total_inc_tax'], $toQuote['currency']);
        $breakdown = __('fields.subscription_price_breakdown_short', [
            'ex_tax' => $pricing->formatMoney($toQuote['subtotal_ex_tax'], $toQuote['currency']),
            'tax' => $pricing->formatMoney($toQuote['tax_amount'], $toQuote['currency']),
            'vat' => rtrim(rtrim(number_format($toQuote['tax_percent'], 2, '.', ''), '0'), '.'),
        ]);

        if ((float) $fromQuote['total_inc_tax'] === (float) $toQuote['total_inc_tax']
            && $fromPeriod === $this->billingPeriod
        ) {
            return [
                'label' => __('fields.subscription_confirm_price_same'),
                'value' => trim($formattedPrice . ' ' . $suffix) . ' — ' . $breakdown,
            ];
        }

        if ((float) $toQuote['total_inc_tax'] > (float) $fromQuote['total_inc_tax']) {
            return [
                'label' => __('fields.subscription_confirm_price_increase'),
                'value' => trim($formattedPrice . ' ' . $suffix) . ' — ' . $breakdown,
            ];
        }

        return [
            'label' => __('fields.subscription_confirm_price_decrease'),
            'value' => trim($formattedPrice . ' ' . $suffix) . ' — ' . $breakdown,
        ];
    }

    public function nextBillingDate(): ?Carbon
    {
        $subscription = $this->currentSubscription;
        $plan = $this->currentPlan;

        if (! $subscription?->start_date || ! $plan) {
            return null;
        }

        if ($plan->span === Plan::SPAN_ONE_TIME || $plan->span_duration === 'unlimited') {
            return null;
        }

        if ((float) $plan->price === 0.0) {
            return null;
        }

        $start = Carbon::parse($subscription->start_date);
        $period = SubscriptionPricingService::instance()
            ->normalizeBillingPeriod($subscription->billing_period ?: $plan->span_duration);

        return match ($period) {
            SubscriptionPricingService::BILLING_YEARLY => $start->copy()->addYear(),
            default => $start->copy()->addMonth(),
        };
    }

    protected function limitStatus(?int $value): string
    {
        if ($value === null || $value < 0) {
            return 'unlimited';
        }

        return 'limited';
    }

    protected function limitIsUpgrade(?int $current, ?int $previous): bool
    {
        if ($current === null || $current < 0) {
            return $previous !== null && $previous >= 0;
        }

        if ($previous === null || $previous < 0) {
            return false;
        }

        return $current > $previous;
    }

    protected function formatLimit(?int $value): string
    {
        if ($value === null || $value < 0) {
            return __('fields.unlimited');
        }

        return (string) $value;
    }

    public function render()
    {
        return view('livewire.manage-subscription');
    }
}
