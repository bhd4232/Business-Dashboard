<?php

namespace App\Filament\Resources\Accounts\RelationManagers;

use App\Models\TransactionLedger;
use App\Support\Lang;
use App\Support\RecordReference;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class LedgersRelationManager extends RelationManager
{
    protected static string $relationship = 'ledgers';

    protected static ?string $title = 'Transaction History';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Transaction History');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('transaction_date')->date()->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(TransactionLedger::TYPES[$state] ?? $state)),
                TextColumn::make('direction')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(TransactionLedger::DIRECTIONS[$state] ?? $state))
                    ->color(fn (string $state): string => $state === 'in' ? 'success' : 'danger'),
                TextColumn::make('amount')->moneyWithoutTrailingZeroes('BDT')->sortable(),
                TextColumn::make('note')->formatStateUsing(fn (?string $state): ?string => TransactionLedger::noteForScreen($state))->limit(50)->placeholder('-'),
                TextColumn::make('reference_type')
                    ->label(__('Reference'))
                    ->formatStateUsing(fn (?string $state, TransactionLedger $record): ?string => RecordReference::label($state, $record->reference_id))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.accounts.ledger-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->extraAttributes(['class' => 'zz-account-ledgers'])
            ->filters([
                SelectFilter::make('type')->label(__('Type'))->options(Lang::map(TransactionLedger::TYPES)),
                SelectFilter::make('direction')->label(__('Direction'))->options(Lang::map(TransactionLedger::DIRECTIONS)),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('transaction_date', 'desc');
    }
}
