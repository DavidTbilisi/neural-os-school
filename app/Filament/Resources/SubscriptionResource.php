<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SubscriptionResource\Pages;
use App\Models\Subscription;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** Read-only: state changes only come from TBC payments and the learner's own cancel. */
class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationGroup = 'People';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('current_period_end', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('user.name')->searchable(),
                Tables\Columns\TextColumn::make('user.email')->searchable(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state) => match ($state) {
                        Subscription::ACTIVE => 'success',
                        Subscription::PAST_DUE => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('current_period_end')->dateTime()->sortable(),
                Tables\Columns\TextColumn::make('created_at')->label('Since')->date()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options([
                    Subscription::ACTIVE => 'Active',
                    Subscription::PAST_DUE => 'Past due',
                    Subscription::CANCELLED => 'Cancelled',
                ]),
            ]);
    }

    public static function getWidgets(): array
    {
        return [SubscriptionResource\Widgets\RevenueOverview::class];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSubscriptions::route('/')];
    }
}
