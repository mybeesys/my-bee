@php
    $logoUrl = filament()->getBrandLogo();
    $usesFullBrandLogo = filled($logoUrl)
        && $logoUrl === system_brand_logo_url()
        && system_brand_logo_url() !== system_logo_icon_url();
@endphp

<style>
    .login-product {
        display: inline-flex;
        direction: ltr;
        align-items: center;
        gap: 0.12rem;
        margin-top: 1rem;
        padding: 0.2rem;
        border-radius: 999px;
        background: #fff;
        border: 1px solid #efe8d6;
        box-shadow: 0 1px 2px rgba(28, 25, 23, 0.04);
    }

    .login-product__item {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.32rem;
        min-height: 2rem;
        padding: 0.28rem 0.9rem;
        border-radius: 999px;
        color: #78716c;
        background: transparent;
        font-family: Cairo, sans-serif;
        font-size: 0.82rem;
        font-weight: 700;
        line-height: 1;
        letter-spacing: 0;
        white-space: nowrap;
        text-decoration: none;
    }

    .tenant-login-page a.login-product__item,
    .tenant-login-page a.login-product__item:hover,
    .tenant-login-page a.login-product__item:focus,
    .tenant-login-page a.login-product__item:active {
        color: #78716c;
        background: transparent;
        text-decoration: none;
    }

    .tenant-login-page a.login-product__item:hover,
    .tenant-login-page a.login-product__item:focus-visible {
        color: #6a5014;
        background: rgba(235, 184, 30, 0.16);
    }

    .tenant-login-page a.login-product__item:focus-visible {
        outline: 2px solid #ebb81e;
        outline-offset: 2px;
    }

    .login-product__item.is-current {
        background: #ebb81e;
        color: #1c1917;
        box-shadow: inset 0 0 0 1px rgba(180, 130, 10, 0.08);
    }

    .login-product__icon {
        width: 0.78rem;
        height: 0.78rem;
        display: block;
        flex: none;
    }

    .tenant-login-error {
        margin-bottom: 0.85rem;
        padding: 0.7rem 0.9rem;
        border-radius: 0.75rem;
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
        font-family: Cairo, sans-serif;
        font-size: 0.88rem;
        font-weight: 700;
        line-height: 1.4;
    }
</style>

<div class="tenant-login-page" dir="{{ __('filament-panels::layout.direction') }}">
    <div class="tenant-login-card">
        <div class="tenant-login-card__accent" aria-hidden="true"></div>

        <div class="tenant-login-card__grid">
            {{-- Form column (right in RTL) --}}
            <div class="tenant-login-card__form">
                <p class="tenant-login-card__eyebrow">
                    {{ __('fields.login_company_heading') }}
                </p>

                {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, scopes: $this->getRenderHookScopes()) }}

                @if ($errors->any())
                    <div class="tenant-login-error" role="alert">
                        {{ $errors->first() }}
                    </div>
                @endif

                <x-filament-panels::form
                    id="form"
                    method="post"
                    action="{{ url('/login') }}"
                    wire:submit="authenticate"
                    class="tenant-login-form"
                >
                    @csrf
                    {{ $this->form }}

                    <x-filament-panels::form.actions
                        :actions="$this->getCachedFormActions()"
                        :full-width="$this->hasFullWidthFormActions()"
                        class="tenant-login-form-actions"
                    />
                </x-filament-panels::form>

                {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, scopes: $this->getRenderHookScopes()) }}

                @if (filament()->hasTenantRegistration())
                    <div class="tenant-login-register-cta">
                        <span class="tenant-login-register-cta__text">
                            {{ __('fields.login_register_prompt') }}
                        </span>
                        <a
                            href="{{ \App\Filament\Tenant\Pages\ChooseRegistrationPlan::getUrl() }}"
                            class="tenant-login-register-cta__link"
                            wire:navigate
                        >
                            {{ __('fields.login_register_cta') }}
                        </a>
                    </div>
                @endif
            </div>

            {{-- Brand column (left in RTL) --}}
            <div class="tenant-login-card__brand">
                <div class="tenant-login-brand__inner">
                    @if ($logoUrl)
                        <img
                            src="{{ $logoUrl }}"
                            alt="{{ config('app.name', 'MY BEE') }}"
                            class="tenant-login-brand__logo"
                        />
                    @endif

                    @unless ($usesFullBrandLogo)
                        <p class="tenant-login-brand__name">{{ config('app.name', 'MY BEE') }}</p>
                    @endunless

                    <nav class="login-product" aria-label="{{ __('fields.product_switch') }}">
                        <span class="login-product__item is-current" aria-current="page">My Bee Lite</span>
                        <a class="login-product__item" href="https://mybeesystem.net/login" rel="noopener noreferrer">
                            <span>My Bee</span>
                            <svg class="login-product__icon" viewBox="0 0 16 16" aria-hidden="true">
                                <path d="M4 12 12 4M7 4h5v5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </a>
                    </nav>

                    <h2 class="tenant-login-brand__title">
                        {{ __('fields.login_welcome_title') }}
                    </h2>

                    <p class="tenant-login-brand__text">
                        {{ __('fields.login_welcome_text') }}
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
