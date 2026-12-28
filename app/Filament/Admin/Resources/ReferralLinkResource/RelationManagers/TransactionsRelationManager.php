<?php

namespace App\Filament\Admin\Resources\ReferralLinkResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'transactions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('referrals.transactions');
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('idempotency_key')
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('entry_type')
                    ->label(__('referrals.entry_type'))
                    ->formatStateUsing(fn (string $state): string => static::translateToken($state)),
                Tables\Columns\TextColumn::make('points')->label(__('referrals.points')),
                Tables\Columns\TextColumn::make('idempotency_key')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('note')
                    ->label(__('referrals.note'))
                    ->formatStateUsing(fn (?string $state): string => $state ? static::translateToken($state) : '—'),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->label(__('referrals.created_at')),
            ])
            ->emptyStateHeading(__('referrals.empty_ledger'));
    }

    protected static function translateToken(string $state): string
    {
        foreach ([$state.'_entry', $state] as $key) {
            $translated = __('referrals.'.$key);

            if ($translated !== 'referrals.'.$key) {
                return $translated;
            }
        }

        return $state;
    }
}
