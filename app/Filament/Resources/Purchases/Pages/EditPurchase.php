<?php

namespace App\Filament\Resources\Purchases\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Purchases\Pages\Concerns\SummarisesPurchaseForm;
use App\Filament\Resources\Purchases\PurchaseResource;
use App\Filament\Resources\Purchases\Support\PurchaseDocumentActions;
use App\Support\ListHeaderActions;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;

/**
 * Edit purchase (owner request 2026-11-05, redesign): the layout lives in {@see \App\Filament\Resources\Purchases\Schemas\PurchaseForm}.
 * The Save button stays in the page header on a wide screen; on a phone the Save / Cancel row sits at the end of the form
 * (CSS `.zz-pe-*` in theme.css) and the floating Save bar (partials/floating-save.blade.php) comes up once something has
 * changed.
 */
class EditPurchase extends EditRecord
{
    use HasStickyHeaderFormActions;
    use SummarisesPurchaseForm;

    protected static string $resource = PurchaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ListHeaderActions::menu([
                PurchaseDocumentActions::make('pi'),
                PurchaseDocumentActions::make('ci'),
                PurchaseDocumentActions::make('pl'),
            ]),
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
