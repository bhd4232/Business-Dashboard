<?php

namespace App\Filament\Resources\Warehouses\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\Warehouses\WarehouseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListWarehouses extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = WarehouseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(WarehouseResource::class),
            CreateAction::make()
                ->label(__('Add warehouse'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
