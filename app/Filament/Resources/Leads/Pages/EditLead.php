<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Leads\LeadResource;
use App\Support\ListHeaderActions;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditLead extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ListHeaderActions::menu([
                ViewAction::make(),
                DeleteAction::make(),
            ]),
            $this->getStickySaveFormAction(),
        ];
    }
}
