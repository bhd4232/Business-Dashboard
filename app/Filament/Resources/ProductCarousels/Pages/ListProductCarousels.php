<?php

namespace App\Filament\Resources\ProductCarousels\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\ProductCarousels\ProductCarouselResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListProductCarousels extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ProductCarouselResource::class;

    public function getTitle(): string
    {
        return __('Homepage Carousels');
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
            TrashedRecords::linkAction(ProductCarouselResource::class),
            CreateAction::make()
                ->label(__('New carousel'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }
}
