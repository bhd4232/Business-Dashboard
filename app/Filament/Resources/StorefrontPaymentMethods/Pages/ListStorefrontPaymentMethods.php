<?php

namespace App\Filament\Resources\StorefrontPaymentMethods\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontPaymentMethods\StorefrontPaymentMethodResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListStorefrontPaymentMethods extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StorefrontPaymentMethodResource::class;

    public function getTitle(): string
    {
        return __('Payment Methods');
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
            TrashedRecords::linkAction(StorefrontPaymentMethodResource::class),
            CreateAction::make()
                ->label(__('New payment method'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }
}
