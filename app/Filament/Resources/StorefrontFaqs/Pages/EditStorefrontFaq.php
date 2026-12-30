<?php

namespace App\Filament\Resources\StorefrontFaqs\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontFaqs\StorefrontFaqResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontFaq extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontFaqResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            DeleteAction::make(),
            $this->getStickySaveFormAction(),
        ];
    }
}
