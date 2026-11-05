<?php

namespace App\Filament\Resources\Purchases\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Purchases\Pages\Concerns\SummarisesPurchaseForm;
use App\Filament\Resources\Purchases\PurchaseResource;
use App\Filament\Resources\Purchases\Support\PurchaseDocumentActions;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;

/**
 * Edit purchase (owner request 2026-11-05, redesign): the layout lives in {@see \App\Filament\Resources\Purchases\Schemas\PurchaseForm}.
 * The Save button stays in the page header on a wide screen; on a phone the same Save / Cancel row sticks to the bottom
 * of the screen above the app's bottom bar (CSS `.zz-pe-*` in theme.css).
 */
class EditPurchase extends EditRecord
{
    use HasStickyHeaderFormActions;
    use SummarisesPurchaseForm;

    protected static string $resource = PurchaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PurchaseDocumentActions::make('pi'),
            PurchaseDocumentActions::make('ci'),
            PurchaseDocumentActions::make('pl'),
            ViewAction::make(),
            $this->getStickySaveFormAction(),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()->label(__('Save changes')),
            $this->getCancelFormAction(),
        ];
    }

    public function getFormActionsContentComponent(): Component
    {
        return parent::getFormActionsContentComponent()->extraAttributes(['class' => 'zz-pe-footer']);
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-pe-page'];
    }
}
