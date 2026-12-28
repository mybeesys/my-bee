<?php

namespace App\Filament\Tenant\Pages;

use App\Models\PointTransaction;
use App\Models\ReferralLink;
use App\Services\ReferralService;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

class ShareAndEarn extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-gift';

    protected static ?string $slug = 'share-and-earn';

    protected static ?int $navigationSort = 8;

    protected static string $view = 'filament.tenant.pages.share-and-earn';

    public ?ReferralLink $link = null;

    public function getTitle(): string|Htmlable
    {
        return __('referrals.share_and_earn');
    }

    public static function getNavigationLabel(): string
    {
        return __('referrals.share_and_earn_nav');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('fields.navigation_group_favourites');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return filament()->auth()->check();
    }

    public function mount(): void
    {
        $user = filament()->auth()->user();
        abort_unless($user, 403);

        $referrals = app(ReferralService::class);
        $this->link = $referrals->createForUser($user);
        $referrals->rememberOwnerFingerprint($this->link, request());
    }

    public function getViewData(): array
    {
        $ids = ReferralLink::query()
            ->where('user_id', filament()->auth()->id())
            ->pluck('id');

        $ledger = PointTransaction::query()
            ->whereIn('referral_link_id', $ids)
            ->latest('id')
            ->limit(25)
            ->get();

        return [
            'url' => $this->link?->publicUrl(),
            'visits' => (int) ReferralLink::query()->whereIn('id', $ids)->sum('total_shares'),
            'signups' => (int) ReferralLink::query()->whereIn('id', $ids)->sum('total_signups'),
            'balance' => (int) ReferralLink::query()->whereIn('id', $ids)->sum('points_balance'),
            'ledger' => $ledger,
            'steps' => config('referrals.how_it_works_steps', []),
            'locale' => app()->getLocale(),
        ];
    }

    /**
     * @param  Collection<int, PointTransaction>  $ledger
     */
    public static function entryLabel(PointTransaction $row): string
    {
        return match ($row->entry_type) {
            PointTransaction::TYPE_SHARE_REWARD => __('referrals.share_reward_entry'),
            PointTransaction::TYPE_SIGNUP_REWARD => __('referrals.signup_reward_entry'),
            PointTransaction::TYPE_ADMIN_ADJUSTMENT => __('referrals.admin_adjustment'),
            PointTransaction::TYPE_REVERSAL => __('referrals.reversal'),
            default => $row->entry_type,
        };
    }
}
