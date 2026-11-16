<?php

namespace App\Filament\Resources\Accounts\Tables;

use App\Models\Account;
use App\Support\GuardedDelete;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use App\Support\Lang;

class AccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(Account::TYPES)[$state] ?? $state)
                    ->sortable(),
                TextColumn::make('balance')
                    ->label(__('Balance'))
                    ->state(fn (Account $record): float => $record->balance())
                    ->moneyWithoutTrailingZeroes('BDT'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')->options(Lang::map(Account::TYPES)),
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->visible(fn (Account $record): bool => ! $record->isSystem()),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Account $record): bool => ! $record->isSystem())
            ->toolbarActions([BulkActionGroup::make([GuardedDelete::bulkAction()])]);
    }
}
