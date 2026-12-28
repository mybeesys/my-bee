@php
    $appName = config('app.name', 'MyBee');
    $logoUrl = system_brand_logo_url();
    $inviterName = $inviterDisplayName ?? $link->owner_name;
    $t = fn (string $key) => __("referrals.{$key}");
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $appName }} — {{ $t('share_and_earn') }}</title>
    @if ($icon = system_logo_icon_url())
        <link rel="icon" href="{{ $icon }}">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --ref-canvas: #faf8f4;
            --ref-bg: #fffefb;
            --ref-surface: #ffffff;
            --ref-ink: #1c1917;
            --ref-muted: #78716c;
            --ref-primary: #eab308;
            --ref-primary-strong: #ca8a04;
            --ref-honey: #fbbf24;
            --ref-ring: rgba(234, 179, 8, .34);
            --ref-shadow: 0 8px 28px rgba(28, 25, 23, .06);
            --ref-shadow-lg: 0 18px 48px rgba(28, 25, 23, .08);
            --ref-radius: 1.25rem;
            --ref-hairline: rgba(234, 179, 8, .14);
            --ref-focus: 0 0 0 3px rgba(234, 179, 8, .35);
        }

        * { box-sizing: border-box; }

        html { scroll-behavior: smooth; }

        html, body {
            margin: 0;
            min-height: 100%;
        }

        body {
            font-family: Inter, ui-sans-serif, system-ui, sans-serif;
            background-color: var(--ref-canvas);
            color: var(--ref-ink);
            position: relative;
            isolation: isolate;
            line-height: 1.5;
        }

        html[lang="ar"] body {
            font-family: Cairo, Inter, ui-sans-serif, system-ui, sans-serif;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            z-index: -2;
            pointer-events: none;
            background:
                radial-gradient(920px 440px at 100% -8%, rgba(251, 191, 36, .16), transparent 62%),
                radial-gradient(780px 380px at -5% 20%, rgba(234, 179, 8, .12), transparent 58%),
                linear-gradient(180deg, var(--ref-bg) 0%, var(--ref-canvas) 100%);
        }

        .wrap {
            width: min(1160px, calc(100% - 2rem));
            margin: 0 auto;
            padding: 1.15rem 0 4.5rem;
        }

        .site-header {
            margin-bottom: clamp(1.1rem, 2.8vw, 1.75rem);
            display: grid;
            gap: .85rem;
        }

        .site-brand {
            display: flex;
            justify-content: center;
            align-items: center;
            text-decoration: none;
            position: relative;
            padding: .35rem 0 .15rem;
        }

        .site-brand::before {
            content: '';
            position: absolute;
            width: 5.25rem;
            height: 5.25rem;
            border-radius: 50%;
            background:
                radial-gradient(circle, rgba(254, 243, 199, .85) 0%, transparent 72%),
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='48' height='84' viewBox='0 0 48 84'%3E%3Cg fill='none' stroke='%23ca8a04' stroke-width='.75' stroke-opacity='.35'%3E%3Cpath d='M24 1 44 12.5v23L24 47 4 35.5v-23Z'/%3E%3Cpath d='M24 20 34 26v14l-10 6-10-6V26Z'/%3E%3C/g%3E%3C/svg%3E") center / 40px 70px no-repeat;
            opacity: .55;
            pointer-events: none;
        }

        .site-brand__logo {
            position: relative;
            z-index: 1;
            max-height: clamp(2.35rem, 6.5vw, 3rem);
            width: auto;
            max-width: min(220px, 72vw);
            object-fit: contain;
            filter: drop-shadow(0 6px 14px rgba(234, 179, 8, .12));
        }

        .site-brand__fallback {
            position: relative;
            z-index: 1;
            font-weight: 800;
            font-size: 1.25rem;
            letter-spacing: -.02em;
            color: #854d0e;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .invite-pill {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            background: #fff;
            color: #854d0e;
            border-radius: 999px;
            padding: .42rem .88rem;
            font-size: .8125rem;
            font-weight: 700;
            border: 1px solid var(--ref-hairline);
            box-shadow: 0 4px 16px rgba(234, 179, 8, .1);
        }

        .invite-pill svg {
            width: 1rem;
            height: 1rem;
            flex-shrink: 0;
            color: var(--ref-primary-strong);
        }

        .lang-switch {
            display: inline-flex;
            align-items: center;
            padding: .2rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, .85);
            border: 1px solid var(--ref-hairline);
            box-shadow: var(--ref-shadow);
            gap: .15rem;
        }

        .lang-switch button {
            appearance: none;
            border: 0;
            background: transparent;
            color: var(--ref-muted);
            font: inherit;
            font-size: .75rem;
            font-weight: 800;
            letter-spacing: .04em;
            padding: .38rem .62rem;
            border-radius: 999px;
            cursor: pointer;
            transition: background .18s ease, color .18s ease, transform .18s ease;
        }

        .lang-switch button:hover {
            color: var(--ref-ink);
        }

        .lang-switch button.is-active {
            background: linear-gradient(180deg, #fef3c7, #fde68a);
            color: #854d0e;
            box-shadow: 0 2px 8px rgba(234, 179, 8, .22);
        }

        .lang-switch button:focus-visible {
            outline: none;
            box-shadow: var(--ref-focus);
        }

        .showcase-card {
            background: var(--ref-surface);
            border: 1px solid var(--ref-hairline);
            border-radius: 1.65rem;
            box-shadow: var(--ref-shadow-lg);
            padding: clamp(1.25rem, 3vw, 2rem);
            position: relative;
            overflow: hidden;
            opacity: 0;
            transform: translate3d(0, 16px, 0);
            animation: ref-enter .75s cubic-bezier(.22, 1, .36, 1) forwards;
            animation-delay: 80ms;
        }

        .showcase-card::before {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: radial-gradient(520px 280px at 12% 0%, rgba(254, 243, 199, .45), transparent 68%);
        }

        .showcase-card__grid {
            display: grid;
            gap: clamp(1.35rem, 3vw, 2rem);
            position: relative;
            z-index: 1;
        }

        @media (min-width: 900px) {
            .showcase-card__grid {
                grid-template-columns: minmax(0, 1.05fr) minmax(0, .95fr);
                align-items: start;
            }
        }

        .showcase-copy {
            display: grid;
            gap: 1rem;
            min-width: 0;
        }

        .hero-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            font-size: .78rem;
            font-weight: 700;
            color: #a16207;
            background: #fffdf5;
            border: 1px solid rgba(234, 179, 8, .22);
            border-radius: 999px;
            padding: .36rem .78rem;
            width: fit-content;
        }

        .hero-eyebrow svg {
            width: .92rem;
            height: .92rem;
        }

        .hero-title {
            margin: 0;
            font-size: clamp(1.95rem, 4.6vw, 3rem);
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -.03em;
            text-wrap: balance;
            max-width: 15ch;
        }

        .hero-title .accent {
            color: #a16207;
            background: linear-gradient(135deg, #ca8a04, #eab308);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            font-style: normal;
        }

        .hero-subtitle {
            margin: 0;
            color: var(--ref-muted);
            font-size: clamp(1rem, 2vw, 1.08rem);
            line-height: 1.62;
            max-width: 36rem;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: .7rem;
            padding-top: .2rem;
        }

        .btn {
            appearance: none;
            border: 0;
            cursor: pointer;
            text-decoration: none;
            border-radius: 999px;
            padding: .88rem 1.4rem;
            font-weight: 800;
            font-size: .94rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .45rem;
            transition: transform .22s cubic-bezier(.22, 1, .36, 1), box-shadow .22s cubic-bezier(.22, 1, .36, 1), background .22s ease, border-color .22s ease;
            will-change: transform;
        }

        .btn:focus-visible {
            outline: none;
            box-shadow: var(--ref-focus);
        }

        .btn svg {
            width: 1.05rem;
            height: 1.05rem;
        }

        .btn-primary {
            background: linear-gradient(180deg, #facc15 0%, var(--ref-primary) 55%, var(--ref-primary-strong) 100%);
            color: #1c1917;
            box-shadow: 0 10px 28px var(--ref-ring), 0 0 0 1px rgba(255, 255, 255, .35) inset;
        }

        .btn-primary:hover {
            transform: translate3d(0, -3px, 0);
            box-shadow: 0 16px 36px rgba(234, 179, 8, .38), 0 0 0 1px rgba(255, 255, 255, .4) inset;
            color: #1c1917;
        }

        .btn-primary:active {
            transform: translate3d(0, 0, 0) scale(.98);
        }

        .btn-ghost {
            background: rgba(255, 255, 255, .9);
            color: var(--ref-ink);
            border: 1px solid rgba(234, 179, 8, .28);
            box-shadow: 0 4px 14px rgba(28, 25, 23, .04);
        }

        .btn-ghost:hover {
            border-color: rgba(234, 179, 8, .42);
            transform: translate3d(0, -2px, 0);
            box-shadow: var(--ref-shadow);
        }

        .btn-ghost:active {
            transform: translate3d(0, 0, 0) scale(.98);
        }

        .feature-stack {
            display: grid;
            gap: .65rem;
            min-width: 0;
        }

        .feature-row {
            display: grid;
            grid-template-columns: auto 1fr;
            gap: .75rem;
            align-items: start;
            padding: .82rem .9rem;
            border-radius: 1rem;
            background: #fffdf8;
            border: 1px solid rgba(234, 179, 8, .12);
            box-shadow: 0 2px 10px rgba(28, 25, 23, .03);
            opacity: 0;
            transform: translate3d(0, 10px, 0);
            animation: ref-enter .62s cubic-bezier(.22, 1, .36, 1) forwards;
        }

        .feature-row:nth-child(1) { animation-delay: 140ms; }
        .feature-row:nth-child(2) { animation-delay: 200ms; }
        .feature-row:nth-child(3) { animation-delay: 260ms; }
        .feature-row:nth-child(4) { animation-delay: 320ms; }

        .feature-row__icon {
            width: 2.35rem;
            height: 2.35rem;
            border-radius: .7rem;
            display: grid;
            place-items: center;
            background: linear-gradient(145deg, #fef9c3, #fff);
            border: 1px solid rgba(234, 179, 8, .18);
            color: #a16207;
            flex-shrink: 0;
        }

        .feature-row__icon svg {
            width: 1.15rem;
            height: 1.15rem;
        }

        .feature-row__title {
            margin: 0 0 .2rem;
            font-size: .92rem;
            font-weight: 800;
            line-height: 1.35;
        }

        .feature-row__line {
            margin: 0;
            font-size: .8rem;
            color: var(--ref-muted);
            line-height: 1.45;
        }

        .trust-strip {
            display: flex;
            flex-wrap: wrap;
            gap: .65rem 1.1rem;
            margin-top: clamp(1.15rem, 2.5vw, 1.5rem);
            padding-top: 1.1rem;
            border-top: 1px solid rgba(234, 179, 8, .14);
            position: relative;
            z-index: 1;
        }

        .trust-item {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            font-size: .8rem;
            font-weight: 700;
            color: #57534e;
        }

        .trust-item svg {
            width: 1rem;
            height: 1rem;
            color: var(--ref-primary-strong);
            flex-shrink: 0;
        }

        .section {
            margin-top: 0;
        }

        .section-head h2 {
            margin: 0 0 .35rem;
            font-size: clamp(1.2rem, 2.4vw, 1.55rem);
            font-weight: 800;
        }

        .section-head p {
            margin: 0;
            color: var(--ref-muted);
            font-size: .94rem;
        }

        .grid {
            display: grid;
            gap: 1rem;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        }

        .card {
            background: var(--ref-surface);
            border-radius: var(--ref-radius);
            padding: 1.15rem 1.2rem;
            box-shadow: var(--ref-shadow);
            border: 1px solid var(--ref-hairline);
        }

        .card h3 {
            margin: 0 0 .4rem;
            font-size: 1rem;
            font-weight: 800;
        }

        .card p {
            margin: 0;
            color: var(--ref-muted);
            font-size: .9rem;
            line-height: 1.55;
        }

        .experience-section {
            scroll-margin-top: 1.25rem;
        }

        .experience-shell {
            background: var(--ref-surface);
            border-radius: 1.4rem;
            padding: 1.3rem;
            box-shadow: var(--ref-shadow-lg);
            border: 1px solid var(--ref-hairline);
            overflow: hidden;
        }

        .tabs {
            display: flex;
            gap: .5rem;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }

        .tab {
            border: 1px solid transparent;
            background: #fef9c3;
            color: #854d0e;
            border-radius: 999px;
            padding: .52rem .95rem;
            font-weight: 700;
            font-size: .88rem;
            cursor: pointer;
            transition: background .15s ease, box-shadow .15s ease;
        }

        .tab:hover { background: #fef3c7; }

        .tab.is-active {
            background: linear-gradient(180deg, #fde68a, var(--ref-primary));
            color: #1c1917;
            box-shadow: 0 4px 14px var(--ref-ring);
        }

        .tab:focus-visible {
            outline: none;
            box-shadow: var(--ref-focus);
        }

        .pane { display: none; min-height: 9rem; }
        .pane.is-active { display: block; animation: fade-in .28s ease; }

        .pane-caption {
            margin: 0 0 .9rem;
            color: var(--ref-muted);
            font-size: .9rem;
        }

        .mock {
            background: linear-gradient(180deg, #fffdf5 0%, #fff 100%);
            border: 1px solid var(--ref-hairline);
            border-radius: 1rem;
            padding: 1rem;
        }

        .mock-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .75rem;
            margin-bottom: .8rem;
            padding-bottom: .7rem;
            border-bottom: 1px dashed rgba(120, 113, 108, .22);
        }

        .mock-title { font-weight: 800; font-size: .92rem; }

        .pill {
            display: inline-flex;
            border-radius: 999px;
            padding: .22rem .6rem;
            font-size: .72rem;
            font-weight: 700;
        }

        .pill--amber { background: #fef3c7; color: #92400e; }
        .pill--green { background: #dcfce7; color: #166534; }
        .pill--sky { background: #e0f2fe; color: #075985; }

        .mock-rows { display: grid; gap: .5rem; }

        .mock-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .75rem;
            background: #fff;
            border-radius: .7rem;
            padding: .62rem .7rem;
            border: 1px solid #f5f5f4;
            font-size: .86rem;
        }

        .mock-invoice-top {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: .6rem;
        }

        .mock-qr {
            width: 3rem;
            height: 3rem;
            border-radius: .45rem;
            border: 1px solid #e7e5e4;
            background:
                linear-gradient(90deg, #1c1917 33%, transparent 33%, transparent 66%, #1c1917 66%) 0 0 / 5px 5px,
                linear-gradient(#1c1917 33%, transparent 33%, transparent 66%, #1c1917 66%) 0 0 / 5px 5px;
            opacity: .7;
        }

        .mock-total {
            font-size: 1.05rem;
            font-weight: 800;
            color: #854d0e;
        }

        .mock-stock-bar {
            height: .42rem;
            border-radius: 999px;
            background: #f5f5f4;
            overflow: hidden;
            margin-top: .45rem;
        }

        .mock-stock-bar span {
            display: block;
            height: 100%;
            width: 68%;
            background: linear-gradient(90deg, var(--ref-primary), var(--ref-honey));
        }

        .cta-band {
            margin-top: 2.5rem;
            background: #fff;
            color: var(--ref-ink);
            border-radius: 1.4rem;
            padding: 1.45rem 1.55rem;
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: center;
            justify-content: space-between;
            box-shadow: var(--ref-shadow-lg);
            border: 1px solid var(--ref-hairline);
        }

        .cta-band p {
            margin: .35rem 0 0;
            color: var(--ref-muted);
            font-size: .92rem;
        }

        .cta-band h2 {
            margin: 0;
            font-size: 1.2rem;
            font-weight: 800;
        }

        @keyframes ref-enter {
            to {
                opacity: 1;
                transform: translate3d(0, 0, 0);
            }
        }

        @keyframes fade-in {
            from { opacity: 0; transform: translate3d(0, 4px, 0); }
            to { opacity: 1; transform: translate3d(0, 0, 0); }
        }

        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            *, *::before, *::after {
                animation: none !important;
                transition: none !important;
            }
            .showcase-card,
            .feature-row {
                opacity: 1;
                transform: none;
            }
            .btn-primary:hover,
            .btn-ghost:hover {
                transform: none;
            }
        }

        @media (max-width: 899px) {
            .hero-title { max-width: none; }
        }
    </style>
</head>
<body>
    <div class="wrap">
        <header class="site-header">
            <a class="site-brand" href="{{ $registerUrl }}" aria-label="{{ $appName }}">
                @if ($logoUrl)
                    <img class="site-brand__logo" src="{{ $logoUrl }}" alt="{{ $appName }}">
                @else
                    <span class="site-brand__fallback">{{ $appName }}</span>
                @endif
            </a>
            <div class="topbar">
                <span class="invite-pill">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" d="M12 3v2M8 5l1 1.7M16 5l-1 1.7"/>
                    <path stroke-linecap="round" d="M20 12v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-5"/>
                    <path stroke-linecap="round" d="M4.5 12h15M12 11v6"/>
                </svg>
                <span data-i18n-invite>{{ __('referrals.invited_by', ['name' => $inviterName]) }}</span>
                </span>

                <div class="lang-switch" role="group" aria-label="Language">
                @foreach (['ar', 'en', 'fr'] as $code)
                    <button
                        type="button"
                        class="{{ $locale === $code ? 'is-active' : '' }}"
                        data-set-locale="{{ $code }}"
                        aria-pressed="{{ $locale === $code ? 'true' : 'false' }}"
                    >{{ $t('lang_'.$code) }}</button>
                @endforeach
            </div>
            </div>
        </header>

        <article class="showcase-card" aria-labelledby="hero-heading">
            <div class="showcase-card__grid">
                <div class="showcase-copy">
                    <p class="hero-eyebrow">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" d="M4 14 8 10 12 14 16 8 20 12"/>
                        </svg>
                        <span data-i18n="share_and_earn">{{ $t('share_and_earn') }}</span>
                    </p>
                    <h1 class="hero-title" id="hero-heading">
                        <span data-i18n="hero_title_prefix">{{ $t('hero_title_prefix') }}</span>
                        <em class="accent" data-i18n="hero_title_accent">{{ $t('hero_title_accent') }}</em>
                    </h1>
                    <p class="hero-subtitle" data-i18n="hero_body">{{ $t('hero_body') }}</p>
                    <div class="actions">
                        <a class="btn btn-primary" href="{{ $registerUrl }}" data-i18n="start_now">{{ $t('start_now') }}</a>
                        <a class="btn btn-ghost" href="#experience" data-scroll-experience>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="14" rx="2"/>
                                <path stroke-linecap="round" d="M8 20h8M12 18v2"/>
                            </svg>
                            <span data-i18n="experience_it">{{ $t('experience_it') }}</span>
                        </a>
                    </div>
                </div>

                <div class="feature-stack">
                    @foreach ($heroFeatures as $index => $feature)
                        <div class="feature-row" data-hero-feature="{{ $index }}">
                            <div class="feature-row__icon" aria-hidden="true">
                                @switch($feature['icon'])
                                    @case('cubes')
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="m12 3 8 4.5v9L12 21l-8-4.5v-9Z"/><path d="m12 12 8-4.5M12 12v9M12 12 4 7.5"/></svg>
                                        @break
                                    @case('store')
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 10h16"/><path d="M5 10 6 4h12l1 6"/><path stroke-linecap="round" d="M6 10v10h12V10"/></svg>
                                        @break
                                    @case('users')
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1"/><circle cx="9" cy="7" r="3"/><path stroke-linecap="round" d="M22 19v-1a3 3 0 0 0-2-2.87M16 4.13a3 3 0 0 1 0 5.74"/></svg>
                                        @break
                                    @default
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M7 4h10v16H7z"/><path d="M9 8h6M9 12h4"/></svg>
                                @endswitch
                            </div>
                            <div>
                                <p class="feature-row__title" data-hero-feature-title>{{ $feature['titles'][$locale] ?? '' }}</p>
                                <p class="feature-row__line" data-hero-feature-line>{{ $feature['lines'][$locale] ?? '' }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="trust-strip" role="list">
                @foreach (['trust_check_1', 'trust_check_2', 'trust_check_3'] as $trustKey)
                    <span class="trust-item" role="listitem">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 6 9 17l-5-5"/></svg>
                        <span data-i18n="{{ $trustKey }}">{{ $t($trustKey) }}</span>
                    </span>
                @endforeach
            </div>
        </article>

        <section class="section" style="margin-top: 2.65rem;">
            <div class="section-head">
                <h2 data-i18n="roles_title">{{ $t('roles_title') }}</h2>
            </div>
            <div class="grid">
                @foreach ($roles as $index => $role)
                    <article class="card" data-role-card="{{ $index }}">
                        <h3 data-role-title>{{ $role['titles'][$locale] ?? '' }}</h3>
                        <p data-role-body>{{ $role['bodies'][$locale] ?? '' }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        <section class="section experience-section" id="experience">
            <div class="section-head">
                <h2 data-i18n="preview_title">{{ $t('preview_title') }}</h2>
                <p data-i18n="preview_subtitle">{{ $t('preview_subtitle') }}</p>
            </div>
            <div class="experience-shell" data-preview>
                <div class="tabs" role="tablist">
                    @foreach ($previewTabs as $index => $tab)
                        <button
                            type="button"
                            class="tab {{ $index === 0 ? 'is-active' : '' }}"
                            data-tab="{{ $tab['key'] }}"
                            data-preview-tab="{{ $index }}"
                            role="tab"
                            aria-selected="{{ $index === 0 ? 'true' : 'false' }}"
                        >
                            <span data-preview-tab-title>{{ $tab['titles'][$locale] ?? '' }}</span>
                        </button>
                    @endforeach
                </div>

                @foreach ($previewTabs as $index => $tab)
                    <div
                        class="pane {{ $index === 0 ? 'is-active' : '' }}"
                        data-pane="{{ $tab['key'] }}"
                        data-preview-pane="{{ $index }}"
                        role="tabpanel"
                        @if ($index !== 0) hidden @endif
                    >
                        <p class="pane-caption" data-preview-caption>{{ $tab['bodies'][$locale] ?? '' }}</p>
                        <div class="mock">
                            @if ($tab['key'] === 'orders')
                                <div class="mock-toolbar">
                                    <span class="mock-title" data-i18n="preview_order_no">{{ $t('preview_order_no') }}</span>
                                    <span class="pill pill--amber" data-i18n="preview_order_status">{{ $t('preview_order_status') }}</span>
                                </div>
                                <div class="mock-rows">
                                    <div class="mock-row">
                                        <span data-i18n="preview_order_no">{{ $t('preview_order_no') }}</span>
                                        <span class="pill pill--green" data-i18n="preview_status_confirmed">{{ $t('preview_status_confirmed') }}</span>
                                    </div>
                                    <div class="mock-row">
                                        <strong data-i18n="preview_store_customer">{{ $t('preview_store_customer') }}</strong>
                                        <span class="pill pill--amber" data-i18n="preview_order_status">{{ $t('preview_order_status') }}</span>
                                    </div>
                                </div>
                            @elseif ($tab['key'] === 'invoice')
                                <div class="mock-invoice-top">
                                    <div>
                                        <div class="mock-title" data-i18n="preview_invoice_no">{{ $t('preview_invoice_no') }}</div>
                                        <div class="mock-total">SAR 287.20</div>
                                    </div>
                                    <div class="mock-qr" aria-hidden="true"></div>
                                </div>
                                <div class="mock-row">
                                    <span data-i18n="preview_invoice_vat_qr">{{ $t('preview_invoice_vat_qr') }}</span>
                                    <span class="pill pill--sky" data-i18n="preview_invoice_ready">{{ $t('preview_invoice_ready') }}</span>
                                </div>
                            @else
                                <div class="mock-toolbar">
                                    <span class="mock-title" data-i18n="preview_stock_item">{{ $t('preview_stock_item') }}</span>
                                    <span class="pill pill--green" data-i18n="preview_stock_qty">{{ $t('preview_stock_qty') }}</span>
                                </div>
                                <div class="mock-row">
                                    <strong data-i18n="preview_stock_item">{{ $t('preview_stock_item') }}</strong>
                                    <span data-i18n="preview_stock_qty">{{ $t('preview_stock_qty') }}</span>
                                </div>
                                <div class="mock-stock-bar" aria-hidden="true"><span></span></div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="cta-band">
            <div>
                <h2 data-i18n="bottom_cta">{{ $t('bottom_cta') }}</h2>
                <p data-i18n="bottom_cta_body">{{ $t('bottom_cta_body') }}</p>
            </div>
            <a class="btn btn-primary" href="{{ $registerUrl }}" data-i18n="start_now">{{ $t('start_now') }}</a>
        </section>
    </div>

    <script type="application/json" id="ref-landing-payload">@json($landingPayload)</script>
    <script>
        (function () {
            const payload = JSON.parse(document.getElementById('ref-landing-payload').textContent);
            const storageKey = payload.localeCookie;
            const appTitleBase = @json($appName);
            let currentLocale = payload.locale;

            function formatInvite(locale) {
                const template = payload.strings[locale].invited_by || '';
                return template.replace(':name', payload.inviterName);
            }

            function translateKey(locale, key) {
                return (payload.strings[locale] && payload.strings[locale][key]) || '';
            }

            function applyLocale(locale) {
                if (!payload.locales.includes(locale)) {
                    return;
                }

                currentLocale = locale;
                const dir = locale === 'ar' ? 'rtl' : 'ltr';

                document.documentElement.lang = locale;
                document.documentElement.dir = dir;

                document.querySelectorAll('[data-i18n]').forEach(function (node) {
                    const key = node.getAttribute('data-i18n');
                    node.textContent = translateKey(locale, key);
                });

                const invite = document.querySelector('[data-i18n-invite]');
                if (invite) {
                    invite.textContent = formatInvite(locale);
                }

                document.querySelectorAll('[data-hero-feature]').forEach(function (row) {
                    const index = parseInt(row.getAttribute('data-hero-feature'), 10);
                    const feature = payload.heroFeatures[index];
                    if (!feature) {
                        return;
                    }
                    const title = row.querySelector('[data-hero-feature-title]');
                    const line = row.querySelector('[data-hero-feature-line]');
                    if (title) {
                        title.textContent = feature.titles[locale] || '';
                    }
                    if (line) {
                        line.textContent = feature.lines[locale] || '';
                    }
                });

                document.querySelectorAll('[data-role-card]').forEach(function (card) {
                    const index = parseInt(card.getAttribute('data-role-card'), 10);
                    const role = payload.roles[index];
                    if (!role) {
                        return;
                    }
                    const title = card.querySelector('[data-role-title]');
                    const body = card.querySelector('[data-role-body]');
                    if (title) {
                        title.textContent = role.titles[locale] || '';
                    }
                    if (body) {
                        body.textContent = role.bodies[locale] || '';
                    }
                });

                document.querySelectorAll('[data-preview-tab]').forEach(function (btn) {
                    const index = parseInt(btn.getAttribute('data-preview-tab'), 10);
                    const tab = payload.previewTabs[index];
                    const title = btn.querySelector('[data-preview-tab-title]');
                    if (tab && title) {
                        title.textContent = tab.titles[locale] || '';
                    }
                });

                document.querySelectorAll('[data-preview-pane]').forEach(function (pane) {
                    const index = parseInt(pane.getAttribute('data-preview-pane'), 10);
                    const tab = payload.previewTabs[index];
                    const caption = pane.querySelector('[data-preview-caption]');
                    if (tab && caption) {
                        caption.textContent = tab.bodies[locale] || '';
                    }
                });

                document.querySelectorAll('[data-set-locale]').forEach(function (button) {
                    const code = button.getAttribute('data-set-locale');
                    const active = code === locale;
                    button.classList.toggle('is-active', active);
                    button.setAttribute('aria-pressed', active ? 'true' : 'false');
                });

                document.title = appTitleBase + ' — ' + translateKey(locale, 'share_and_earn');

                try {
                    localStorage.setItem(storageKey, locale);
                } catch (error) {
                    /* ignore */
                }

                const maxAge = 60 * 60 * 24 * 365;
                document.cookie = storageKey + '=' + encodeURIComponent(locale) + ';path=/;max-age=' + maxAge + ';samesite=lax';
            }

            document.querySelectorAll('[data-set-locale]').forEach(function (button) {
                button.addEventListener('click', function () {
                    applyLocale(button.getAttribute('data-set-locale'));
                });
            });

            try {
                const stored = localStorage.getItem(storageKey);
                if (stored && stored !== currentLocale && payload.locales.includes(stored)) {
                    applyLocale(stored);
                }
            } catch (error) {
                /* ignore */
            }

            document.querySelectorAll('[data-preview]').forEach(function (root) {
                const tabs = root.querySelectorAll('[data-tab]');
                const panes = root.querySelectorAll('[data-pane]');

                tabs.forEach(function (tab) {
                    tab.addEventListener('click', function () {
                        const key = tab.getAttribute('data-tab');

                        tabs.forEach(function (item) {
                            item.classList.remove('is-active');
                            item.setAttribute('aria-selected', 'false');
                        });

                        panes.forEach(function (pane) {
                            pane.classList.remove('is-active');
                            pane.setAttribute('hidden', '');
                        });

                        tab.classList.add('is-active');
                        tab.setAttribute('aria-selected', 'true');

                        const pane = root.querySelector('[data-pane="' + key + '"]');
                        if (pane) {
                            pane.classList.add('is-active');
                            pane.removeAttribute('hidden');
                        }
                    });
                });
            });

            function scrollToExperience() {
                const el = document.getElementById('experience');
                if (!el) {
                    return;
                }
                const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                el.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
            }

            document.querySelectorAll('[data-scroll-experience]').forEach(function (trigger) {
                trigger.addEventListener('click', function (event) {
                    if (trigger.getAttribute('href') === '#experience') {
                        event.preventDefault();
                        scrollToExperience();
                        if (window.history && window.history.replaceState) {
                            window.history.replaceState(null, '', '#experience');
                        }
                    }
                });
            });

            if (window.location.hash === '#experience') {
                requestAnimationFrame(scrollToExperience);
            }
        })();
    </script>
</body>
</html>