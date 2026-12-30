<?php

namespace App\Filament\Resources\Resellers\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Resellers\Actions\ResellerPasswordActions;
use App\Filament\Resources\Resellers\Actions\ResellerPortalOpenAction;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Support\ListHeaderActions;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditReseller extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = ResellerResource::class;

    public function getRelationManagers(): array
    {
        // Store Orders/Products are read-only reference tables; the view page
        // keeps them, while the edit form stays a focused applicant/reseller card.
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->color('gray'),
            ResellerPortalOpenAction::make(),
            ListHeaderActions::menu([
                ResellerPasswordActions::setPassword(),
                ResellerPasswordActions::emailResetLink(),
            ]),
            $this->getStickySaveFormAction(),
        ];
    }
}
