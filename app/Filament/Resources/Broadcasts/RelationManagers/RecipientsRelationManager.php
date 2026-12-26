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
                TextColumn::make('name')->searchable()->placeholder('-'),
                TextColumn::make('phone')->searchable(),
                TextColumn::make('recipient_type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(BroadcastRecipient::TYPES)[$state] ?? (string) $state),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'sent' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?string $state): string => Lang::map(BroadcastRecipient::STATUSES)[$state] ?? (string) $state),
                TextColumn::make('channel_used')->placeholder('-'),
                TextColumn::make('error')->limit(60)->tooltip(fn (?BroadcastRecipient $record): ?string => $record?->error)->placeholder('-'),
                TextColumn::make('sent_at')->dateTime()->placeholder('-'),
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
