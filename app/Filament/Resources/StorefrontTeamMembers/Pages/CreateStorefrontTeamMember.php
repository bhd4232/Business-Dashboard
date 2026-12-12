<?php

namespace App\Filament\Resources\StorefrontTeamMembers\Pages;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontTeamMembers\StorefrontTeamMemberResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontTeamMember extends CreateRecord
{
    protected static string $resource = StorefrontTeamMemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
        ];
    }
}
