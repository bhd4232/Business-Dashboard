<?php

namespace App\Filament\Resources\StorefrontPages\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontPages\StorefrontPageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListStorefrontPages extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StorefrontPageResource::class;

    public function getTitle(): string
    {
        return __('Storefront Pages');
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
            TrashedRecords::linkAction(StorefrontPageResource::class),
            CreateAction::make()
                ->label(__('New page'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }
}
