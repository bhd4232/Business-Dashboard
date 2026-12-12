<?php

namespace App\Filament\Resources\UserRoles\Pages;

use App\Filament\Concerns\HasSettingsPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\UserRoles\UserRoleResource;
use App\Filament\Resources\Users\UserResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListUserRoles extends ListRecords
{
    use HasSettingsPageDesign;

    protected static string $resource = UserRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToUsers')
                ->label(__('Back to Users'))
                ->icon(Heroicon::OutlinedUserGroup)
                ->color('gray')
                ->url(fn (): string => UserResource::getUrl('index')),
            TrashedRecords::linkAction(UserRoleResource::class),
            CreateAction::make(),
        ];
    }
}