<?php

namespace App\Filament\Resources\CustomerBlacklists\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\CustomerBlacklists\CustomerBlacklistResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomerBlacklist extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = CustomerBlacklistResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
        ];
    }
}
