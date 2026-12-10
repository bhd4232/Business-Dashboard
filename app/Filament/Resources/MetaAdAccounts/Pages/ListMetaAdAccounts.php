<?php

namespace App\Filament\Resources\MetaAdAccounts\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\MetaAdAccounts\MetaAdAccountResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListMetaAdAccounts extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = MetaAdAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(MetaAdAccountResource::class),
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
