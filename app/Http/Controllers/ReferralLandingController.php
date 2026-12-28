<?php

namespace App\Http\Controllers;

use App\Models\ReferralLink;
use App\Services\ReferralService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;

class ReferralLandingController extends Controller
{
    /** @var list<string> */
    private const LANDING_LOCALES = ['ar', 'en', 'fr'];

    public function show(string $code, Request $request, ReferralService $referrals): View
    {
        $link = ReferralLink::query()->where('code', $code)->first();

        if (! $link || ! $link->is_active) {
            return view('referrals.unavailable', [
                'code' => $code,
                'locale' => app()->getLocale(),
            ]);
        }

        $referrals->recordVisitAndReward($link, $request);

        $locale = $this->resolveLandingLocale($request);
        app()->setLocale($locale);

        if ($request->has('lang') && in_array($request->query('lang'), self::LANDING_LOCALES, true)) {
            $this->queueLocaleCookie($request, $locale);
        }

        $inviterDisplayName = $referrals->displayInviterName($link->owner_name);
        $registerUrl = $referrals->registrationUrl($link, $request);
        $landingPayload = $this->buildLandingPayload($locale, $inviterDisplayName, $registerUrl);

        return view('referrals.landing', [
            'link' => $link,
            'inviterDisplayName' => $inviterDisplayName,
            'locale' => $locale,
            'dir' => $locale === 'ar' ? 'rtl' : 'ltr',
            'registerUrl' => $registerUrl,
            'heroFeatures' => $landingPayload['heroFeatures'],
            'roles' => $landingPayload['roles'],
            'previewTabs' => $landingPayload['previewTabs'],
            'showcaseActivities' => $landingPayload['showcaseActivities'],
            'landingPayload' => $landingPayload,
            'utmQuery' => http_build_query($referrals->utmParams($request)),
        ]);
    }

    private function resolveLandingLocale(Request $request): string
    {
        $cookieName = config('referrals.landing_locale_cookie', 'mybee_ref_locale');

        $lang = $request->query('lang');
        if (is_string($lang) && in_array($lang, self::LANDING_LOCALES, true)) {
            return $lang;
        }

        $cookie = $request->cookie($cookieName);
        if (is_string($cookie) && in_array($cookie, self::LANDING_LOCALES, true)) {
            return $cookie;
        }

        return 'ar';
    }

    private function queueLocaleCookie(Request $request, string $locale): void
    {
        Cookie::queue(cookie(
            config('referrals.landing_locale_cookie', 'mybee_ref_locale'),
            $locale,
            60 * 24 * 365,
            '/',
            null,
            $request->isSecure(),
            false,
            false,
            'lax'
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLandingPayload(string $locale, string $inviterName, string $registerUrl): array
    {
        $strings = [];
        foreach (self::LANDING_LOCALES as $loc) {
            $strings[$loc] = trans('referrals', [], $loc);
        }

        $heroFeatures = array_values(array_map(function (array $row): array {
            $item = [
                'key' => $row['key'],
                'icon' => $row['icon'] ?? 'receipt',
                'titles' => [],
                'lines' => [],
            ];

            foreach (self::LANDING_LOCALES as $loc) {
                $item['titles'][$loc] = $row['title_'.$loc] ?? $row['title_en'] ?? '';
                $item['lines'][$loc] = $row['hero_line_'.$loc] ?? $row['body_'.$loc] ?? $row['body_en'] ?? '';
            }

            return $item;
        }, array_slice(config('referrals.features', []), 0, 4)));

        $mapLocalized = function (array $rows) {
            return array_values(array_map(function (array $row): array {
                $item = ['key' => $row['key'] ?? null, 'titles' => [], 'bodies' => []];
                foreach (self::LANDING_LOCALES as $loc) {
                    $item['titles'][$loc] = $row['title_'.$loc] ?? $row['title_en'] ?? '';
                    $item['bodies'][$loc] = $row['body_'.$loc] ?? $row['caption_'.$loc] ?? $row['body_en'] ?? $row['caption_en'] ?? '';
                }

                return $item;
            }, $rows));
        };

        $showcaseActivities = array_values(array_map(function (array $row): array {
            $logo = $row['logo'] ?? null;
            if (is_string($logo) && $logo !== '' && ! str_starts_with($logo, 'http')) {
                $logo = asset(ltrim($logo, '/'));
            }

            return [
                'key' => $row['key'] ?? null,
                'logo' => $logo,
                'initials' => $row['initials'] ?? mb_substr($row['name_ar'] ?? '?', 0, 1),
                'accent' => $row['accent'] ?? '#eab308',
                'names' => [
                    'ar' => $row['name_ar'] ?? '',
                    'en' => $row['name_en'] ?? '',
                    'fr' => $row['name_fr'] ?? '',
                ],
                'promos' => [
                    'ar' => $row['promo_ar'] ?? '',
                    'en' => $row['promo_en'] ?? '',
                    'fr' => $row['promo_fr'] ?? '',
                ],
                'categories' => [
                    'ar' => $row['category_ar'] ?? '',
                    'en' => $row['category_en'] ?? '',
                    'fr' => $row['category_fr'] ?? '',
                ],
            ];
        }, config('referrals.landing_showcase_activities', [])));

        return [
            'locale' => $locale,
            'locales' => self::LANDING_LOCALES,
            'inviterName' => $inviterName,
            'registerUrl' => $registerUrl,
            'strings' => $strings,
            'heroFeatures' => $heroFeatures,
            'roles' => $mapLocalized(config('referrals.roles', [])),
            'previewTabs' => $mapLocalized(config('referrals.preview_tabs', [])),
            'showcaseActivities' => $showcaseActivities,
            'localeCookie' => config('referrals.landing_locale_cookie', 'mybee_ref_locale'),
        ];
    }
}