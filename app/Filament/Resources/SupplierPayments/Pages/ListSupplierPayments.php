<?php

namespace App\Filament\Resources\SupplierPayments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListSupplierPayments extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = SupplierPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), TrashedRecords::linkAction(SupplierPaymentResource::class)];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
