<?php

namespace App\Filament\Resources\Broadcasts\RelationManagers;

use App\Models\BroadcastRecipient;
use App\Support\Lang;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class RecipientsRelationManager extends RelationManager
{
    protected static string $relationship = 'recipients';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Recipients');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable(['name', 'phone'])
                    ->placeholder('-')
                    ->weight('medium')
                    ->description(fn (BroadcastRecipient $record): ?string => $record->phone),
                TextColumn::make('recipient_type')
                    ->label(__('Type'))
                    ->formatStateUsing(fn (?string $state): string => Lang::map(BroadcastRecipient::TYPES)[$state] ?? (string) $state),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'sent' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => Lang::map(BroadcastRecipient::STATUSES)[$state] ?? (string) $state)
                    ->description(fn (BroadcastRecipient $record): ?string => $record->error ? str($record->error)->limit(60)->toString() : null)
                    ->tooltip(fn (?BroadcastRecipient $record): ?string => $record?->error),
                TextColumn::make('sent_at')->dateTime()->placeholder('-'),
                TextColumn::make('channel_used')->label(__('Channel'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.broadcasts.recipient-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->options(Lang::map(BroadcastRecipient::STATUSES)),
            ]);
    }
}
