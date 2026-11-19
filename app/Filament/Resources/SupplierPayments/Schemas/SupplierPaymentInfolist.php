<?php

namespace App\Filament\Resources\SupplierPayments\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SupplierPaymentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Payment'))->columnSpanFull()->schema([
                TextEntry::make('payment_number')->label(__('Payment Number')),
                TextEntry::make('supplier.name')->label(__('Supplier')),
                TextEntry::make('account.name')->label(__('Account')),
                TextEntry::make('payment_date')->date(),
                TextEntry::make('amount')->moneyWithoutTrailingZeroes('BDT'),
                TextEntry::make('method')->badge(),
                TextEntry::make('reference'),
            ])->columns(2),
            TextEntry::make('note')->columnSpanFull(),
        ]);
    }
}
