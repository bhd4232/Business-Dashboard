<?php

namespace App\Filament\Resources\UserRoles\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\UserRoles\UserRoleResource;
use App\Models\UserRole;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditUserRole extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = UserRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
            DeleteAction::make()
                ->before(function (UserRole $record, DeleteAction $action): void {
                    if (($why = $record->deleteRefusal()) !== null) {
                        Notification::make()->title(__('Not deleted'))->body($why)->danger()->persistent()->send();
                        $action->halt();
                    }
                }),
        ];
    }
}
