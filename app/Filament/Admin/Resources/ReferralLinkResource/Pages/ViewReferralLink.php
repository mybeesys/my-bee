<?php

namespace App\Filament\Admin\Resources\ReferralLinkResource\Pages;

use App\Filament\Admin\Resources\ReferralLinkResource;
use App\Services\ReferralService;
use Filament\Actions;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewReferralLink extends ViewRecord
{
    protected static string $resource = ReferralLinkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
            Actions\Action::make('recalculate')
                ->label(__('referrals.recalculate'))
                ->requiresConfirmation()
                ->action(fn () => app(ReferralService::class)->recalculateBalances($this->record)),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->schema([
                Infolists\Components\TextEntry::make('code')->copyable()->label(__('referrals.code')),
                Infolists\Components\TextEntry::make('owner_name')->label(__('referrals.owner_name')),
                Infolists\Components\TextEntry::make('phone')->label(__('referrals.phone')),
                Infolists\Components\IconEntry::make('is_active')->boolean()->label(__('referrals.active')),
                Infolists\Components\TextEntry::make('total_shares')->label(__('referrals.visits')),
                Infolists\Components\TextEntry::make('total_signups')->label(__('referrals.signups')),
                Infolists\Components\TextEntry::make('points_balance')->label(__('referrals.balance')),
                Infolists\Components\TextEntry::make('publicUrl')
                    ->state(fn () => $this->record->publicUrl())
                    ->copyable()
                    ->label(__('referrals.your_link')),
            ])->columns(2),
        ]);
    }
}
