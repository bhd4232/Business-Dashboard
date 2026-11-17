<?php

namespace App\Filament\Resources\ProjectSettlements\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ProjectSettlements\ProjectSettlementResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListProjectSettlements extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ProjectSettlementResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
