<?php

namespace App\Filament\Resources\InvestorRequests\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\InvestorRequests\InvestorRequestResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListInvestorRequests extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = InvestorRequestResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
