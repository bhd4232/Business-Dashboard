<?php

namespace App\Filament\Resources\ResellerCommissions\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ResellerCommissions\ResellerCommissionResource;
use App\Support\InfoTip;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class ListResellerCommissions extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ResellerCommissionResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Reseller profits'),
            __('These rows are created and kept in sync by orders. Change the order to change a profit; staff cannot edit the ledger by hand.'),
        );
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
