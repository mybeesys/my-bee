<?php

namespace App\Filament\Admin\Resources\ReferralLinkResource\Pages;

use App\Filament\Admin\Resources\ReferralLinkResource;
use App\Services\ReferralService;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\EditRecord;

class EditReferralLink extends EditRecord
{
    protected static string $resource = ReferralLinkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\Action::make('recalculate')
                ->label(__('referrals.recalculate'))
                ->requiresConfirmation()
                ->action(function (): void {
                    app(ReferralService::class)->recalculateBalances($this->record);
                    $this->refreshFormData(['points_balance']);
                }),
            Actions\Action::make('adjust')
                ->label(__('referrals.adjust'))
                ->form([
                    Forms\Components\TextInput::make('points')->numeric()->required()->label(__('referrals.points')),
                    Forms\Components\TextInput::make('note')->label(__('referrals.note')),
                ])
                ->action(function (array $data): void {
                    app(ReferralService::class)->adjustPoints(
                        $this->record,
                        (int) $data['points'],
                        filament()->auth()->user(),
                        $data['note'] ?? null,
                    );
                    $this->refreshFormData(['points_balance']);
                }),
        ];
    }
}
