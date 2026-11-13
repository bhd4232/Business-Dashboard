<?php

namespace App\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

trait HasStickyHeaderFormActions
{
    protected function getStickySaveFormAction(): Action
    {
        $hasFormWrapper = $this->hasFormWrapper();
        $submitMethod = $this->getSubmitFormLivewireMethodName();

        return Action::make('saveChanges')
            ->label($this instanceof CreateRecord ? __('Create') : __('Save changes'))
            ->extraAttributes(
                $this instanceof CreateRecord && $this->canCreateAnother()
                    ? ['data-create-another' => 'true']
                    : [],
            )
            ->submit($hasFormWrapper ? $submitMethod : null)
            ->formId($hasFormWrapper ? 'form' : null)
            ->action($hasFormWrapper ? null : $submitMethod)
            ->keyBindings(['mod+s']);
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCancelFormAction(),
        ];
    }
}
