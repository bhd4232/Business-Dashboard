<?php

namespace App\Filament\Resources\Offers\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Offers\OfferResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListOffers extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = OfferResource::class;

    public function getTitle(): string
    {
        return __('Offers');
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(OfferResource::class),
            CreateAction::make()
                ->label(__('New offer'))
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
