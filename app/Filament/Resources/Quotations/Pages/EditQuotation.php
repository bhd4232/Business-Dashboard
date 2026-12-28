<?php

namespace App\Filament\Resources\Quotations\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Quotations\QuotationResource;
use App\Support\ListHeaderActions;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditQuotation extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = QuotationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ListHeaderActions::menu([
                DeleteAction::make()
                    ->visible(fn (): bool => ! $this->getRecord()->converted_order_id),
            ]),
            $this->getStickySaveFormAction(),
        ];
    }
}
