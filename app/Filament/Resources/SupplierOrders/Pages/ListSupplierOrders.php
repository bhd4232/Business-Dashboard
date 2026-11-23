<?php

namespace App\Filament\Resources\SupplierOrders\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SupplierOrders\SupplierOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListSupplierOrders extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = SupplierOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(SupplierOrderResource::class),
            CreateAction::make(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
