<?php

namespace App\Filament\Resources\Accounts\Tables;

use App\Models\Account;
use App\Support\GuardedDelete;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Account'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Account $record): string => __(Account::TYPES[$record->type] ?? $record->type)),

                TextColumn::make('balance')
                    ->label(__('Balance'))
                    ->state(fn (Account $record): float => $record->balance())
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->description(fn (Account $record): string => $record->isSystem() ? __('System account') : __('Manual account')),

                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),

                ViewColumn::make('phone_card')
                    ->view('filament.accounts.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('Type'))->options(array_map(fn (string $label): string => __($label), Account::TYPES)),
                TernaryFilter::make('is_active')->label(__('Active status')),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('primary'),
                ActionGroup::make([
                    EditAction::make()->visible(fn (Account $record): bool => ! $record->isSystem()),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Account $record): bool => ! $record->isSystem())
            ->toolbarActions([BulkActionGroup::make([GuardedDelete::bulkAction()])]);
    }
}
