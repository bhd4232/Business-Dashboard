<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use App\Filament\Resources\Suppliers\Support\SupplierViewData;
use App\Models\Supplier;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class SupplierInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.suppliers.view-head')->columnSpanFull(),
                View::make('filament.suppliers.view-facts')->columnSpanFull(),
                View::make('filament.suppliers.view-details')->columnSpanFull(),

                Section::make(__('Supplier account'))
                    ->icon('heroicon-o-scale')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                    ->infoTip(__('What we still owe this supplier, from his goods received, the goods he took and the advance he collected. The invoice balance above is separate.'))
                    ->columnSpanFull()
                    ->visible(fn (Supplier $record): bool => $record->hasConsignmentAccount())
                    ->schema([
                        TextEntry::make('account_balance')
                            ->label(fn (Supplier $record): string => SupplierViewData::balanceWording($record->accountStatement()->balance()))
                            ->state(fn (Supplier $record): float => abs($record->accountStatement()->balance()))
                            ->moneyWithoutTrailingZeroes('BDT')
                            ->weight('bold'),
                        TextEntry::make('account_received')
                            ->label(__('Value of goods received'))
                            ->state(fn (Supplier $record): float => $record->accountStatement()->valueReceived)
                            ->moneyWithoutTrailingZeroes('BDT'),
                        TextEntry::make('account_taken')
                            ->label(__('Goods taken'))
                            ->state(fn (Supplier $record): float => $record->accountStatement()->goodsTaken)
                            ->moneyWithoutTrailingZeroes('BDT'),
                        TextEntry::make('account_advance')
                            ->label(__('Customer advance'))
                            ->state(fn (Supplier $record): float => $record->accountStatement()->customerAdvance)
                            ->moneyWithoutTrailingZeroes('BDT'),
                        TextEntry::make('account_given')
                            ->label(__('Total we gave'))
                            ->state(fn (Supplier $record): float => $record->accountStatement()->totalGiven())
                            ->moneyWithoutTrailingZeroes('BDT'),
                    ])
                    ->columns(3),

            ]);
    }
}
