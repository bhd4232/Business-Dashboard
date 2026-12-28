<?php

namespace App\Filament\Resources\StorefrontCheckoutAttempts\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\StorefrontCheckoutAttempts\StorefrontCheckoutAttemptResource;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontCheckoutAttempts extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontCheckoutAttemptResource::class;
}
