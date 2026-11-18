<?php

namespace App\Filament\Resources\Purchases\Pages;

use App\Filament\Resources\Purchases\Pages\Concerns\SummarisesPurchaseForm;
use App\Filament\Resources\Purchases\PurchaseResource;
use App\Filament\Resources\Purchases\Schemas\PurchaseWizard;
use App\Filament\Resources\Purchases\Support\PurchaseWizardData;
use App\Filament\Resources\SupplierImports\SupplierImportResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Create purchase as five short steps (owner request 2026-11-05, design Option B): Supplier, Items, Costs, Trade
 * documents (optional), Review. The steps live in {@see PurchaseWizard}; the edit page keeps the one-page form.
 */
class CreatePurchase extends CreateRecord
{
    use HasWizard {
        getWizardComponent as protected wizardWithoutExtraActions;
    }
    use SummarisesPurchaseForm;

    protected static string $resource = PurchaseResource::class;

    /**
     * @return array<int, Step>
     */
    public function getSteps(): array
    {
        return PurchaseWizard::steps();
    }

    /** The last step shows "Create & add another" next to "Create purchase". */
    public function getWizardComponent(): Component
    {
        return $this->wizardWithoutExtraActions()
            ->submitAction(new HtmlString(
                $this->getCreateAnotherFormAction()->toHtml().$this->getCreateFormAction()->toHtml()
            ));
    }

    /**
     * The wizard draws its own footer buttons, so the page's form actions are not cached by the usual route; they are
     * registered here so that Create / Create & add another / Cancel can open their confirmation pop-ups.
     */
    public function cacheInteractsWithHeaderActions(): void
    {
        parent::cacheInteractsWithHeaderActions();

        foreach ($this->getFormActions() as $action) {
            $this->cacheAction($action);
        }
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-pw-page'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('supplierImport')
                ->label(__('Import from supplier link'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => SupplierImportResource::canViewAny())
                ->url(SupplierImportResource::getUrl('index')),
            Action::make('saveDraft')
                ->label(__('Save as draft'))
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->action(fn () => $this->saveAsDraft()),
        ];
    }

    /** Saves what is filled in as a Draft (no stock change), from any step. */
    public function saveAsDraft(): void
    {
        $this->data['status'] = 'draft';

        try {
            $this->form->validate();
        } catch (ValidationException $exception) {
            $steps = PurchaseWizardData::stepsWithErrors(array_keys($exception->errors()));

            Notification::make()
                ->title(__('Finish these steps first: :steps', ['steps' => implode(', ', $steps)]))
                ->danger()
                ->send();

            throw $exception;
        }

        $this->create();
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label(__('Create purchase'))
            ->action(fn () => $this->create())
            ->requiresConfirmation(fn (): bool => $this->isCreatingAsReceived())
            ->modalHeading(__('Create this purchase as received?'))
            ->modalDescription(fn (): string => __(':count pcs will be added to stock now. Cancelling the purchase later takes them out again.', [
                'count' => \App\Support\BanglaDigits::numberFormat($this->formSummary()['pieces']),
            ]))
            ->modalSubmitActionLabel(__('Create and receive'));
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()
            ->label(__('Create & add another'))
            ->action(fn () => $this->createAnother())
            ->requiresConfirmation(fn (): bool => $this->isCreatingAsReceived())
            ->modalHeading(__('Create this purchase as received?'))
            ->modalDescription(fn (): string => __(':count pcs will be added to stock now. Cancelling the purchase later takes them out again.', [
                'count' => \App\Support\BanglaDigits::numberFormat($this->formSummary()['pieces']),
            ]))
            ->modalSubmitActionLabel(__('Create and receive'));
    }

    /** Cancel asks first when something has been typed, so a slip does not lose the work. */
    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')
            ->label(__('Cancel'))
            ->color('gray')
            ->requiresConfirmation(fn (): bool => PurchaseWizardData::hasEntries($this->data ?? []))
            ->modalHeading(__('Leave without saving?'))
            ->modalDescription(__('What you filled in on this page will be lost.'))
            ->modalSubmitActionLabel(__('Leave'))
            ->action(fn () => $this->redirect($this->previousUrl ?? static::getResource()::getUrl('index')));
    }

    private function isCreatingAsReceived(): bool
    {
        return ($this->data['status'] ?? 'draft') === 'received';
    }
}
