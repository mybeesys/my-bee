<?php

namespace App\Filament\Admin\Resources\ReferralLinkResource\RelationManagers;

use App\Models\ReferralEvent;
use App\Services\ReferralService;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    public static function getTitle(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): string
    {
        return __('referrals.events');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('event_type')
            ->columns([
                Tables\Columns\TextColumn::make('event_type')
                    ->label(__('referrals.event_type'))
                    ->formatStateUsing(fn (string $state): string => __('referrals.'.$state)),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('referrals.status'))
                    ->formatStateUsing(fn (string $state): string => __('referrals.'.$state)),
                Tables\Columns\TextColumn::make('referredUser.email')->label(__('fields.email')),
                Tables\Columns\TextColumn::make('rejection_reason')->label(__('referrals.rejection_reason')),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->label(__('referrals.created_at')),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label(__('referrals.approve'))
                    ->visible(fn (ReferralEvent $record): bool => $record->isPending())
                    ->action(fn (ReferralEvent $record) => app(ReferralService::class)->approveSignupEvent($record, filament()->auth()->user())),
                Tables\Actions\Action::make('reject')
                    ->label(__('referrals.reject'))
                    ->form([
                        Forms\Components\TextInput::make('reason')->required()->label(__('referrals.rejection_reason')),
                    ])
                    ->action(function (ReferralEvent $record, array $data): void {
                        app(ReferralService::class)->rejectOrReverseEvent($record, $data['reason'], filament()->auth()->user());
                    }),
            ])
            ->emptyStateHeading(__('referrals.empty_ledger'));
    }
}
