<?php

namespace App\Filament\Resources\ExchangeRates\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ExchangeRates\ExchangeRateResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListExchangeRates extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ExchangeRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(ExchangeRateResource::class),
            CreateAction::make()->extraAttributes(['data-header-pinned' => true]),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
