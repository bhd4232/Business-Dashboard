<?php

namespace App\Filament\Resources\TransactionLedgers\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class TransactionLedgerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.transaction-ledgers.view-head')->columnSpanFull(),
            View::make('filament.transaction-ledgers.view-facts')->columnSpanFull(),
            View::make('filament.transaction-ledgers.view-details')->columnSpanFull(),
        ]);
    }
}
