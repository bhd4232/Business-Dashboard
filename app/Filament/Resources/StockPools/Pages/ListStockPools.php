<?php

namespace App\Filament\Resources\StockPools\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StockPools\StockPoolResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ListStockPools extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StockPoolResource::class;

    public function getTitle(): string
    {
        return __('Shared Stock Pools');
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StockPoolResource::class),
            Action::make('bulkLink')
                ->label(__('Bulk link products'))
                ->icon(Heroicon::OutlinedSquares2x2)
                ->color('gray')
                ->url(BulkLinkStockPools::getUrl()),
            CreateAction::make()
                ->label(__('Link products'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }
}
