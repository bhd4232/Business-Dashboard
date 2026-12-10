<?php

namespace App\Filament\Resources\ChannelPartners\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ChannelPartners\ChannelPartnerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListChannelPartners extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ChannelPartnerResource::class;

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
