<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\ReferralLinkResource\Pages;
use App\Filament\Admin\Resources\ReferralLinkResource\RelationManagers;
use App\Models\ReferralLink;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ReferralLinkResource extends Resource
{
    protected static ?string $model = ReferralLink::class;

    protected static ?string $navigationIcon = 'heroicon-o-gift';

    protected static ?string $slug = 'referral-links';

    protected static ?int $navigationSort = 8;

    public static function getModelLabel(): string
    {
        return __('referrals.guest_link');
    }

    public static function getPluralModelLabel(): string
    {
        return __('referrals.guest_links');
    }

    public static function getNavigationLabel(): string
    {
        return __('referrals.guest_links');
    }

    public static function canAccess(): bool
    {
        $user = filament()->auth()->user();

        return $user instanceof User && $user->isSuperAdminOrSuperVisor();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\TextInput::make('owner_name')
                    ->label(__('referrals.owner_name'))
                    ->required()
                    ->maxLength(120),
                Forms\Components\TextInput::make('phone')
                    ->label(__('referrals.phone'))
                    ->tel()
                    ->maxLength(32),
                Forms\Components\TextInput::make('code')
                    ->label(__('referrals.custom_code'))
                    ->maxLength(64)
                    ->unique(ignoreRecord: true)
                    ->helperText(__('referrals.code')),
                Forms\Components\TextInput::make('share_points_reward')
                    ->label(__('referrals.share_reward'))
                    ->numeric()
                    ->minValue(0),
                Forms\Components\TextInput::make('signup_points_reward')
                    ->label(__('referrals.signup_reward'))
                    ->numeric()
                    ->minValue(0),
                Forms\Components\TextInput::make('daily_share_cap')
                    ->label(__('referrals.daily_cap'))
                    ->numeric()
                    ->minValue(0),
                Forms\Components\Toggle::make('is_active')
                    ->label(__('referrals.active'))
                    ->default(true),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->label(__('referrals.code'))->searchable()->copyable(),
                Tables\Columns\TextColumn::make('owner_name')->label(__('referrals.owner_name'))->searchable(),
                Tables\Columns\TextColumn::make('phone')->label(__('referrals.phone'))->searchable(),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label(__('referrals.active')),
                Tables\Columns\TextColumn::make('total_shares')->label(__('referrals.visits')),
                Tables\Columns\TextColumn::make('total_signups')->label(__('referrals.signups')),
                Tables\Columns\TextColumn::make('points_balance')->label(__('referrals.balance')),
                Tables\Columns\TextColumn::make('user.email')->label(__('fields.user'))->toggleable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')->label(__('referrals.active')),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\EventsRelationManager::class,
            RelationManagers\TransactionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReferralLinks::route('/'),
            'create' => Pages\CreateReferralLink::route('/create'),
            'view' => Pages\ViewReferralLink::route('/{record}'),
            'edit' => Pages\EditReferralLink::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['code', 'owner_name', 'phone'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->code.' — '.$record->owner_name;
    }
}
