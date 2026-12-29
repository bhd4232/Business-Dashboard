<?php

namespace App\Filament\Resources\StorefrontTeamMembers\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontTeamMembers\StorefrontTeamMemberResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontTeamMembers extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontTeamMemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontTeamMemberResource::class),
            CreateAction::make(),
        ];
    }
}
