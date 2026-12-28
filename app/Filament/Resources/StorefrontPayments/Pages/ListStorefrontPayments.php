<?php

namespace App\Filament\Resources\StorefrontPayments\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\StorefrontPayments\StorefrontPaymentResource;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontPayments extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontPaymentResource::class;
}
