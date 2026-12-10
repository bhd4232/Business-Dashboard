<?php

namespace App\Filament\Resources\Broadcasts\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use Filament\Resources\Pages\EditRecord;

class EditBroadcast extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = BroadcastResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
        ];
    }
}
