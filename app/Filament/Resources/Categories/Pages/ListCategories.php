<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListCategories extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CategoryResource::class;

    public function getTitle(): string
    {
        return __('Categories');
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(CategoryResource::class),
            CreateAction::make()
                ->label(__('New category'))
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
