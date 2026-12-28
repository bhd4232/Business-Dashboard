<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\UserRoles\UserRoleResource;
use App\Filament\Resources\Users\UserResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListUsers extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manageRoles')
                ->label(__('Manage Roles'))
                ->icon(Heroicon::OutlinedShieldCheck)
                ->color('gray')
                ->url(fn (): string => UserRoleResource::getUrl('index'))
                ->visible(fn (): bool => UserRoleResource::canAccess()),
            TrashedRecords::linkAction(UserResource::class),
            CreateAction::make(),
        ];
    }
}
