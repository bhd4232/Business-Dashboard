<?php

namespace App\Filament\Resources\Accounts\RelationManagers;

use App\Models\TransactionLedger;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use App\Support\Lang;

class LedgersRelationManager extends RelationManager
{
    protected static string $relationship = 'ledgers';

    protected static ?string $title = 'Transaction History';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('transaction_date')->date()->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('direction')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'in' ? 'success' : 'danger'),
                TextColumn::make('amount')->moneyWithoutTrailingZeroes('BDT')->sortable(),
                TextColumn::make('note')->limit(50)->placeholder('-'),
                TextColumn::make('reference_type')->label(__('Reference'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reference_id')->label(__('Reference ID'))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->options(Lang::map(TransactionLedger::TYPES)),
                SelectFilter::make('direction')->options(Lang::map(TransactionLedger::DIRECTIONS)),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('transaction_date', 'desc');
    }
}
