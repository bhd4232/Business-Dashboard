<?php

namespace App\Filament\Resources\ResellerPayoutRequests\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ResellerPayoutRequests\ResellerPayoutRequestResource;
use App\Support\InfoTip;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class ListResellerPayoutRequests extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ResellerPayoutRequestResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Withdrawal requests'),
            __('A reseller requests a withdrawal; staff approve and pay it, or reject it to release the amount. Mark paid creates a pending debit voucher in Finance.'),
        );
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
