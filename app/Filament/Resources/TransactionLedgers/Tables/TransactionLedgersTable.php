<?php

namespace App\Filament\Resources\TransactionLedgers\Tables;

use App\Models\TransactionLedger;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TransactionLedgersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('account'))
            ->columns([
                TextColumn::make('transaction_date')
                    ->label(__('Date'))
                    ->date()
                    ->sortable()
                    ->description(fn (TransactionLedger $record): string => __(TransactionLedger::TYPES[$record->type] ?? $record->type)),

                TextColumn::make('account.name')
                    ->label(__('Account'))
                    ->searchable()
                    ->sortable()
                    ->placeholder('—')
                    ->description(fn (TransactionLedger $record): string => $record->note ?: '—'),

                TextColumn::make('direction')
                    ->label(__('Direction'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(TransactionLedger::DIRECTIONS[$state] ?? $state))
                    ->color(fn (string $state): string => $state === 'in' ? 'success' : 'danger'),

                TextColumn::make('amount')
                    ->label(__('Amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->color(fn (TransactionLedger $record): string => $record->direction === 'in' ? 'success' : 'danger'),

                TextColumn::make('reference_type')
                    ->label(__('Reference'))
                    ->formatStateUsing(fn (?string $state, TransactionLedger $record): string => filled($state)
                        ? class_basename($state).($record->reference_id ? ' #'.$record->reference_id : '')
                        : '—')
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.transaction-ledgers.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('account_id')
                    ->label(__('Account'))
                    ->relationship('account', 'name')
                    ->searchable(),
                SelectFilter::make('type')
                    ->label(__('Type'))
                    ->options(array_map(fn (string $label): string => __($label), TransactionLedger::TYPES)),
                SelectFilter::make('direction')
                    ->label(__('Direction'))
                    ->options(array_map(fn (string $label): string => __($label), TransactionLedger::DIRECTIONS)),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('primary'),
            ])
            ->defaultSort('transaction_date', 'desc');
    }
}
