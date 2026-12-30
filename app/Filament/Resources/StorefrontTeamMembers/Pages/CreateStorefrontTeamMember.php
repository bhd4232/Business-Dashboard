<?php

namespace App\Filament\Resources\StorefrontTeamMembers\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontTeamMembers\StorefrontTeamMemberResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontTeamMember extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontTeamMemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            $this->getStickySaveFormAction(),
        ];
    }
}
