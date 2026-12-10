<?php

namespace App\Filament\Resources\CourierProviders\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CourierProviders\CourierProviderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListCourierProviders extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CourierProviderResource::class;

    protected function getHeaderActions(): array
    {
        return [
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
