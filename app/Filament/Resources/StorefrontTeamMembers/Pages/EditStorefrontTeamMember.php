<?php

namespace App\Filament\Resources\StorefrontTeamMembers\Pages;

use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontTeamMembers\StorefrontTeamMemberResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontTeamMember extends EditRecord
{
    protected static string $resource = StorefrontTeamMemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            DeleteAction::make(),
        ];
    }
}
