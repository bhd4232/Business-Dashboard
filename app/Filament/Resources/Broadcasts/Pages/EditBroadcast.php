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
            // Every field of a broadcast that is out is locked, so there is nothing to save.
            $this->getStickySaveFormAction()->visible(fn (): bool => $this->getRecord()->isEditable()),
        ];
    }

    public function getPageClasses(): array
    {
        // The recipients under the form are cards on a phone.
        return [...parent::getPageClasses(), 'zz-card-list-page'];
    }
}
