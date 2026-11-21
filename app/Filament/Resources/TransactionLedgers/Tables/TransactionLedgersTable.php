<?php

namespace App\Filament\Resources\TransactionLedgers\Tables;

use App\Models\TransactionLedger;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Lang;

class TransactionLedgersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('account'))
            ->columns([
                TextColumn::make('transaction_date')->date()->sortable(),
                TextColumn::make('account.name')->label(__('Account'))->searchable()->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('direction')->badge()->color(fn (string $state): string => $state === 'in' ? 'success' : 'danger'),
                TextColumn::make('amount')->moneyWithoutTrailingZeroes('BDT')->sortable(),
                TextColumn::make('reference_type')->label(__('Reference'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reference_id')->label(__('Reference ID'))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('account_id')->label(__('Account'))->relationship('account', 'name')->searchable(),
                SelectFilter::make('type')->options(Lang::map(TransactionLedger::TYPES)),
                SelectFilter::make('direction')->options(Lang::map(TransactionLedger::DIRECTIONS)),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('transaction_date', 'desc');
    }
}
