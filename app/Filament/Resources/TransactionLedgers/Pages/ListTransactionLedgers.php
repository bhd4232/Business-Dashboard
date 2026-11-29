<?php

namespace App\Filament\Resources\TransactionLedgers\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\TransactionLedgers\TransactionLedgerResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListTransactionLedgers extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = TransactionLedgerResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
