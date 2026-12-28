<?php

if (!function_exists('get_subscription')) {
    function get_subscription(): ?\App\Models\Subscription
    {
        return get_client()?->subscription;
    }
}

if (!function_exists('get_plan')) {
    function get_plan(): ?\App\Models\Plan
    {
        return get_plan_for_client(get_client());
    }
}

if (!function_exists('get_plan_for_client')) {
    function get_plan_for_client(?\App\Models\Client $client): ?\App\Models\Plan
    {
        return $client?->subscription?->plan;
    }
}

if (!function_exists('plan_allows_store')) {
    function plan_allows_store(): bool
    {
        return (bool) get_plan()?->enable_store;
    }
}

if (!function_exists('plan_allows_mobile_app')) {
    function plan_allows_mobile_app(): bool
    {
        return (bool) get_plan()?->enable_mobile_app;
    }
}

if (!function_exists('plan_allows_multiple_users')) {
    function plan_allows_multiple_users(): bool
    {
        return subscription_plan_limit('users') > 1;
    }
}

if (!function_exists('subscription_store_plan')) {
    function subscription_store_plan(): ?\App\Models\Plan
    {
        return \App\Models\Plan::query()
            ->where('code', \App\Models\Plan::CODE_COMPLETE)
            ->where('active', true)
            ->first();
    }
}

if (!function_exists('subscription_trial_expires_at')) {
    function subscription_trial_expires_at(?\App\Models\Client $client = null): ?\Carbon\Carbon
    {
        $client ??= get_client();

        if (! $client) {
            return null;
        }

        $subscription = $client->subscription;

        if (! $subscription?->start_date) {
            return null;
        }

        $couponMonths = (int) ($subscription->coupon_granted_months ?? 0);

        if ($couponMonths > 0) {
            return \Carbon\Carbon::parse($subscription->start_date)->addMonths($couponMonths)->endOfDay();
        }

        $plan = get_plan_for_client($client);
        $days = (int) ($plan?->restrict_account_after_days ?? 0);

        if ($days <= 0) {
            return null;
        }

        return \Carbon\Carbon::parse($subscription->start_date)->addDays($days)->endOfDay();
    }
}

if (!function_exists('subscription_trial_days')) {
    function subscription_trial_days(?\App\Models\Client $client = null): ?int
    {
        $client ??= get_client();

        if (! $client) {
            return null;
        }

        $subscription = $client->subscription;
        $expiresAt = subscription_trial_expires_at($client);

        if (! $subscription?->start_date || $expiresAt === null) {
            return null;
        }

        return max(1, (int) \Carbon\Carbon::parse($subscription->start_date)->startOfDay()->diffInDays($expiresAt));
    }
}

if (!function_exists('subscription_trial_expired')) {
    function subscription_trial_expired(?\App\Models\Client $client = null): bool
    {
        $expiresAt = subscription_trial_expires_at($client);

        return $expiresAt !== null && now()->greaterThan($expiresAt);
    }
}

if (!function_exists('subscription_account_restricted')) {
    function subscription_account_restricted(?\App\Models\Client $client = null): bool
    {
        if ($client === null) {
            try {
                $client = get_client();
            } catch (\Throwable) {
                return false;
            }
        }

        if (! $client) {
            return false;
        }

        return subscription_trial_expired($client);
    }
}

if (!function_exists('subscription_trial_days_remaining')) {
    function subscription_trial_days_remaining(?\App\Models\Client $client = null): ?int
    {
        $expiresAt = subscription_trial_expires_at($client);

        if ($expiresAt === null) {
            return null;
        }

        if (now()->greaterThan($expiresAt)) {
            return 0;
        }

        return (int) now()->diffInDays($expiresAt, false) + 1;
    }
}

if (!function_exists('subscription_on_free_plan')) {
    function subscription_on_free_plan(?\App\Models\Client $client = null): bool
    {
        if ($client === null) {
            try {
                $client = get_client();
            } catch (\Throwable) {
                return false;
            }
        }

        return get_plan_for_client($client)?->code === \App\Models\Plan::CODE_FREE;
    }
}

if (!function_exists('plan_user_limit')) {
    function plan_user_limit(?\App\Models\Plan $plan = null): int
    {
        $plan ??= get_plan();

        if (! $plan) {
            return 1;
        }

        return match ($plan->code) {
            \App\Models\Plan::CODE_COMPLETE => 2,
            \App\Models\Plan::CODE_FREE, \App\Models\Plan::CODE_BUSINESS => 1,
            default => max(1, (int) $plan->max_allowed_users),
        };
    }
}

if (!function_exists('plan_is_featured')) {
    function plan_is_featured(?\App\Models\Plan $plan = null): bool
    {
        $plan ??= get_plan();

        if (! $plan) {
            return false;
        }

        return $plan->code === \App\Models\Plan::CODE_COMPLETE;
    }
}

if (!function_exists('subscription_plan_limit')) {
    function subscription_plan_limit(string $type, ?\App\Models\Plan $plan = null): int
    {
        $plan ??= get_plan();

        if (! $plan) {
            return -1;
        }

        if ($type === 'users') {
            return plan_user_limit($plan);
        }

        $column = match ($type) {
            'sales_invoices' => 'max_allowed_sales_invoices',
            'purchase_invoices' => 'max_allowed_purchase_invoices',
            'orders' => 'max_allowed_orders',
            'price_offers' => 'max_allowed_price_offers',
            'supply_orders' => 'max_allowed_supply_orders',
            'expenses' => 'max_allowed_expenses',
            'companies' => 'max_allowed_companies',
            default => null,
        };

        if ($column === null) {
            return -1;
        }

        return (int) $plan->{$column};
    }
}

if (!function_exists('subscription_resource_count')) {
    function subscription_resource_count(string $type, ?\App\Models\Client $client = null): int
    {
        $client ??= get_client();

        if (! $client) {
            return 0;
        }

        return match ($type) {
            'sales_invoices' => \App\Models\Invoice::query()
                ->sales()
                ->whereRelation('tenant', 'client_id', $client->id)
                ->where('temp', false)
                ->listedInSalesModule()
                ->count(),
            'purchase_invoices' => \App\Models\Invoice::query()
                ->purchases()
                ->whereRelation('tenant', 'client_id', $client->id)
                ->where('temp', false)
                ->count(),
            'orders' => \App\Models\Order::query()
                ->whereRelation('tenant', 'client_id', $client->id)
                ->count(),
            'price_offers' => \App\Models\PriceOffer::query()
                ->whereRelation('tenant', 'client_id', $client->id)
                ->count(),
            'supply_orders' => \App\Models\SupplyOrder::query()
                ->whereRelation('tenant', 'client_id', $client->id)
                ->count(),
            'expenses' => \App\Models\Expense::query()
                ->whereRelation('tenant', 'client_id', $client->id)
                ->count(),
            'companies' => \App\Models\Tenant::whereBelongsTo($client)->count(),
            'users' => \App\Models\User::query()
                ->where(function ($query) use ($client) {
                    $query->whereHas('tenants', fn ($tenantQuery) => $tenantQuery->where('client_id', $client->id))
                        ->orWhereHas('client', fn ($clientQuery) => $clientQuery->where('id', $client->id));
                })
                ->distinct()
                ->count('users.id'),
            default => 0,
        };
    }
}

if (!function_exists('subscription_resource_maxed_out')) {
    function subscription_resource_maxed_out(string $type, ?\App\Models\Client $client = null): bool
    {
        $client ??= get_client();

        if (! $client) {
            return false;
        }

        $plan = get_plan_for_client($client);

        if (! $plan) {
            return false;
        }

        $max = subscription_plan_limit($type, $plan);

        return $max > 0 && subscription_resource_count($type, $client) >= $max;
    }
}

if (!function_exists('companies_maxed_out')) {
    function companies_maxed_out(): bool
    {
        return subscription_resource_maxed_out('companies');
    }
}

if (!function_exists('users_maxed_out')) {
    function users_maxed_out(): bool
    {
        return subscription_resource_maxed_out('users');
    }
}

if (!function_exists('sales_invoices_maxed_out')) {
    function sales_invoices_maxed_out(): bool
    {
        return subscription_resource_maxed_out('sales_invoices');
    }
}

if (!function_exists('purchases_invoices_maxed_out')) {
    function purchases_invoices_maxed_out(): bool
    {
        return subscription_resource_maxed_out('purchase_invoices');
    }
}

if (!function_exists('orders_maxed_out')) {
    function orders_maxed_out(): bool
    {
        return subscription_resource_maxed_out('orders');
    }
}

if (!function_exists('price_offers_maxed_out')) {
    function price_offers_maxed_out(): bool
    {
        return subscription_resource_maxed_out('price_offers');
    }
}

if (!function_exists('supply_orders_maxed_out')) {
    function supply_orders_maxed_out(): bool
    {
        return subscription_resource_maxed_out('supply_orders');
    }
}

if (!function_exists('subscription_limit_usage')) {
    /**
     * @return array{
     *     used: int,
     *     max: int,
     *     percent: float,
     *     title: string,
     *     body: string,
     *     hint: string,
     *     upgrade_label: string,
     * }|null
     */
    function subscription_limit_usage(string $type, ?\App\Models\Client $client = null): ?array
    {
        $client ??= get_client();

        if (! $client) {
            return null;
        }

        $plan = get_plan_for_client($client);

        if (! $plan) {
            return null;
        }

        $max = subscription_plan_limit($type, $plan);
        $used = subscription_resource_count($type, $client);
        $isMaxed = subscription_resource_maxed_out($type, $client);

        $keys = match ($type) {
            'sales_invoices' => [
                'title' => 'fields.sales_invoices_maxed_out_title',
                'body' => 'fields.sales_invoices_maxed_out_body',
                'hint' => 'fields.sales_invoices_maxed_out_hint',
                'upgrade' => 'fields.sales_invoices_maxed_out_upgrade',
            ],
            'purchase_invoices' => [
                'title' => 'fields.purchase_invoices_maxed_out_title',
                'body' => 'fields.purchase_invoices_maxed_out_body',
                'hint' => 'fields.purchase_invoices_maxed_out_hint',
                'upgrade' => 'fields.purchase_invoices_maxed_out_upgrade',
            ],
            'orders' => [
                'title' => 'fields.orders_maxed_out_title',
                'body' => 'fields.orders_maxed_out_body',
                'hint' => 'fields.orders_maxed_out_hint',
                'upgrade' => 'fields.orders_maxed_out_upgrade',
            ],
            'price_offers' => [
                'title' => 'fields.price_offers_maxed_out_title',
                'body' => 'fields.price_offers_maxed_out_body',
                'hint' => 'fields.price_offers_maxed_out_hint',
                'upgrade' => 'fields.price_offers_maxed_out_upgrade',
            ],
            'supply_orders' => [
                'title' => 'fields.supply_orders_maxed_out_title',
                'body' => 'fields.supply_orders_maxed_out_body',
                'hint' => 'fields.supply_orders_maxed_out_hint',
                'upgrade' => 'fields.supply_orders_maxed_out_upgrade',
            ],
            'users' => [
                'title' => 'fields.users_maxed_out_title',
                'body' => 'fields.users_maxed_out_body',
                'hint' => 'fields.users_maxed_out_hint',
                'upgrade' => 'fields.users_maxed_out_upgrade',
            ],
            default => [],
        };

        if ($max <= 0 || ! $isMaxed || $keys === []) {
            return null;
        }

        $replacements = ['used' => $used, 'max' => $max];

        return [
            'used' => $used,
            'max' => $max,
            'percent' => min(100, ($used / max($max, 1)) * 100),
            'title' => __($keys['title']),
            'body' => __($keys['body'], $replacements),
            'hint' => __($keys['hint']),
            'upgrade_label' => __($keys['upgrade']),
        ];
    }
}

if (!function_exists('subscription_limit_exceeded_message')) {
    function subscription_limit_exceeded_message(string $type, ?\App\Models\Client $client = null): ?string
    {
        $usage = subscription_limit_usage($type, $client);

        return $usage['body'] ?? null;
    }
}

if (!function_exists('subscription_pricing')) {
    /**
     * @return array{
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
     * }
     */
    function subscription_pricing(\App\Models\Plan $plan, ?string $billingPeriod = 'monthly'): array
    {
        return \App\Services\SubscriptionPricingService::instance()->quote($plan, $billingPeriod);
    }
}

if (!function_exists('subscription_vat_percent')) {
    function subscription_vat_percent(): float
    {
        return \App\Services\SubscriptionPricingService::instance()->vatPercent();
    }
}

if (!function_exists('store_registration_plan_selection')) {
    function store_registration_plan_selection(int $planId, string $billingPeriod): void
    {
        session()->put('registration_plan_selection', [
            'plan_id' => $planId,
            'billing_period' => \App\Services\SubscriptionPricingService::instance()->normalizeBillingPeriod($billingPeriod),
        ]);
    }
}

if (!function_exists('registration_plan_selection')) {
    /** @return array{plan_id: int, billing_period: string}|null */
    function registration_plan_selection(): ?array
    {
        $selection = session('registration_plan_selection');

        if (! is_array($selection) || ! isset($selection['plan_id'], $selection['billing_period'])) {
            return null;
        }

        return [
            'plan_id' => (int) $selection['plan_id'],
            'billing_period' => \App\Services\SubscriptionPricingService::instance()->normalizeBillingPeriod((string) $selection['billing_period']),
        ];
    }
}

if (!function_exists('clear_registration_plan_selection')) {
    function clear_registration_plan_selection(): void
    {
        session()->forget('registration_plan_selection');
    }
}

if (!function_exists('registration_selected_plan')) {
    function registration_selected_plan(): ?\App\Models\Plan
    {
        $selection = registration_plan_selection();

        if ($selection === null) {
            return null;
        }

        return \App\Models\Plan::query()->find($selection['plan_id']);
    }
}

if (!function_exists('registration_selection_requires_payment')) {
    function registration_selection_requires_payment(): bool
    {
        $selection = registration_plan_selection();
        $plan = registration_selected_plan();

        if ($selection === null || $plan === null) {
            return false;
        }

        $quote = \App\Services\SubscriptionPricingService::instance()->quote(
            $plan,
            $selection['billing_period']
        );

        return (float) ($quote['total_inc_tax'] ?? 0) > 0;
    }
}

if (!function_exists('registration_paid_client_id')) {
    function registration_paid_client_id(): ?int
    {
        $id = session('registration_paid_client_id');

        return is_numeric($id) ? (int) $id : null;
    }
}

if (!function_exists('registration_paid_client')) {
    function registration_paid_client(): ?\App\Models\Client
    {
        $id = registration_paid_client_id();

        if (! $id) {
            return null;
        }

        return \App\Models\Client::query()->find($id);
    }
}

if (!function_exists('remember_registration_paid_client')) {
    function remember_registration_paid_client(int $clientId): void
    {
        session()->put('registration_paid_client_id', $clientId);
    }
}

if (!function_exists('clear_registration_paid_client')) {
    function clear_registration_paid_client(): void
    {
        session()->forget('registration_paid_client_id');
    }
}

if (!function_exists('registration_has_completed_payment')) {
    function registration_has_completed_payment(): bool
    {
        $client = registration_paid_client()
            ?? (function_exists('get_client') ? get_client() : null);

        if (! $client) {
            return false;
        }

        $planId = registration_plan_selection()['plan_id'] ?? $client->pending_plan_id;

        $query = \App\Models\HyperPayPayment::query()
            ->where('client_id', $client->id)
            ->where('status', \App\Models\HyperPayPayment::STATUS_PAID)
            ->where('source', \App\Models\HyperPayPayment::SOURCE_REGISTRATION);

        if ($planId) {
            $query->where('plan_id', $planId);
        }

        if ($query->exists()) {
            return true;
        }

        $subscription = $client->subscription;

        return $subscription
            && (float) ($subscription->plan?->price ?? 0) > 0
            && filled($subscription->paid_at);
    }
}

