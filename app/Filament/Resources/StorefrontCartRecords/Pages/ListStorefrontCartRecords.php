<?php

namespace App\Filament\Resources\StorefrontCartRecords\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\StorefrontCartRecords\StorefrontCartRecordResource;
use App\Filament\Resources\StorefrontCartRecords\Widgets\StorefrontRecoveryOverview;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontCartRecords extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontCartRecordResource::class;

    protected function getHeaderWidgets(): array
    {
        return [StorefrontRecoveryOverview::class];
    }
}
