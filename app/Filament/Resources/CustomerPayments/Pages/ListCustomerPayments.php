<?php

namespace App\Filament\Resources\CustomerPayments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CustomerPayments\CustomerPaymentResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListCustomerPayments extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CustomerPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), TrashedRecords::linkAction(CustomerPaymentResource::class)];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
