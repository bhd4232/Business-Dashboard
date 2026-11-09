<?php

namespace App\Filament\Resources\ResellerProductPrices\Pages;

use App\Filament\Resources\ResellerProductPrices\ResellerProductPriceResource;
use App\Support\InfoTip;
use Filament\Resources\Pages\ListRecords;

class ListResellerProductPrices extends ListRecords
{
    protected static string $resource = ResellerProductPriceResource::class;

    public function getHeading(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return InfoTip::heading(
            __('Product selling prices'),
            __('The selling price you suggest to resellers for each product without variations. Resellers see it and can set their own price; a product with no suggested price suggests its own sale price.')
        );
    }
}
