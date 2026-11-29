<?php

namespace App\Filament\Resources\StorefrontSettings\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\StorefrontSettings\StorefrontSettingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListStorefrontSettings extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StorefrontSettingResource::class;

    public function getTitle(): string
    {
        return __('Storefront Settings');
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
            CreateAction::make()
                ->label(__('New site'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }
}
