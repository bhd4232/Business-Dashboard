<?php

namespace App\Filament\Resources\InvestorGroups\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\InvestorGroups\InvestorGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListInvestorGroups extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = InvestorGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
