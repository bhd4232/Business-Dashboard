<?php

namespace App\Filament\Resources\TransactionLedgers\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TransactionLedgerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Transaction'))->columnSpanFull()->schema([
                TextEntry::make('account.name')->label(__('Account')),
                TextEntry::make('type')->badge(),
                TextEntry::make('direction')->badge(),
                TextEntry::make('amount')->moneyWithoutTrailingZeroes('BDT'),
                TextEntry::make('transaction_date')->date(),
                TextEntry::make('reference_type')->label(__('Reference Type')),
                TextEntry::make('reference_id')->label(__('Reference ID')),
                TextEntry::make('note')->columnSpanFull(),
            ])->columns(2),
        ]);
    }
}
