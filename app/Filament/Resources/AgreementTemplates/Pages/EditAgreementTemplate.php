<?php

namespace App\Filament\Resources\AgreementTemplates\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\AgreementTemplates\AgreementTemplateResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAgreementTemplate extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = AgreementTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                DeleteAction::make(),
            ])
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->iconButton(),
            $this->getStickySaveFormAction(),
        ];
    }
}
