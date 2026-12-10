<?php

namespace App\Filament\Resources\InvestmentProjects\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\InvestmentProjects\InvestmentProjectResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListInvestmentProjects extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = InvestmentProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [TrashedRecords::linkAction(InvestmentProjectResource::class), CreateAction::make()];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
