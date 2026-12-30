<?php

namespace App\Filament\Resources\Purchases\Pages;

use App\Filament\Resources\Purchases\PurchaseResource;
use App\Filament\Resources\Purchases\Support\PurchaseDocumentActions;
use App\Filament\Resources\Purchases\Support\PurchaseViewData;
use App\Ims\Warehouse\ImportJourneyActions;
use App\Ims\Warehouse\ImportPapers;
use App\Models\Purchase;
use App\Models\PurchaseAttachment;
use App\Services\PurchaseWorkflowService;
use App\Support\Lang;
use App\Support\ListHeaderActions;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ViewPurchase extends ViewRecord
{
    protected static string $resource = PurchaseResource::class;

    /** @var array<string, mixed>|null */
    protected ?array $viewData = null;

    /**
     * The redesigned purchase page (owner request 2026-11-05, design approved): a header card with the trade-document and
     * purchase actions, a main column (items, China to BD costs, costs after arrival), the shipments table, the note, and a
     * side column (payment, supplier, document tracking, trade details) that stays in view on a wide screen. A phone gets
     * the same blocks in one column, with the payment card and the Documents / Edit / Received buttons right under the
     * header. CSS shows the right blocks per width (`.zz-pv-*` in theme.css). The old infolist (PurchaseInfolist) is no
     * longer drawn here.
     */
    public function content(Schema $schema): Schema
    {
        if ($this->hasCombinedRelationManagerTabsWithContent()) {
            return parent::content($schema);
        }

        $block = fn (string $view, string $class, array $data = []): Group => Group::make([View::make($view)->viewData($data)])
            ->extraAttributes(['class' => "zz-pv {$class}"]);

        return $schema->components([
            $block('filament.purchases.head', 'zz-pv-head'),
            $block('filament.purchases.side', 'zz-pv-sidetop zz-pv-ph', ['part' => 'top']),
            $block('filament.purchases.main', 'zz-pv-main'),
            Group::make([$this->getRelationManagersContentComponent()])->extraAttributes(['class' => 'zz-pv zz-pv-rm']),
            $block('filament.purchases.side', 'zz-pv-sidebot zz-pv-ph', ['part' => 'bottom']),
            $block('filament.purchases.note', 'zz-pv-note'),
            $block('filament.purchases.side', 'zz-pv-side zz-pv-dk', ['part' => 'all']),
        ]);
    }

    /**
     * What the page draws, worked out once per request.
     *
     * @return array<string, mixed>
     */
    public function purchaseView(): array
    {
        return $this->viewData ??= PurchaseViewData::for($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            ListHeaderActions::menu([
                PurchaseDocumentActions::make('pi'),
                PurchaseDocumentActions::make('ci'),
                PurchaseDocumentActions::make('pl'),
            ]),
            EditAction::make(),
            $this->advanceStatusAction(),
            $this->uploadPaperAction(),
            $this->cancelPurchaseAction(),
        ];
    }

    /** Upload one paper of the journey: the bank's LC or TT copy, the factory's documents (owner 2026-12-10). */
    protected function uploadPaperAction(): Action
    {
        return Action::make('uploadPaper')
            ->label(__('Upload paper'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->visible(fn (): bool => $this->getRecord()->status !== Purchase::STATUS_CANCELLED && PurchaseResource::canEdit($this->getRecord()))
            // The "Move to …" pop-up opens this on the bank's copy.
            ->fillForm(fn (array $arguments): array => ['kind' => $arguments['kind'] ?? PurchaseAttachment::KIND_FACTORY_DOCUMENTS])
            ->schema([
                Select::make('kind')
                    ->label(__('What is it?'))
                    ->options(array_map(fn (string $label): string => __($label), PurchaseAttachment::KINDS))
                    ->default(PurchaseAttachment::KIND_FACTORY_DOCUMENTS)
                    ->native(false)
                    ->required(),
                FileUpload::make('file')
                    ->label(__('File'))
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                    ->maxSize(10240)
                    ->storeFiles(false)
                    ->required(),
                TextInput::make('label')
                    ->label(__('Name (optional)'))
                    ->maxLength(150),
            ])
            ->action(function (array $data, Action $action): void {
                /** @var Purchase $purchase */
                $purchase = $this->getRecord();
                $file = $data['file'] ?? null;

                if (! $file instanceof UploadedFile || $purchase->company === null) {
                    $action->halt();

                    return;
                }

                [$name, $mime, $bytes] = ImportPapers::read($file);

                try {
                    app(ImportPapers::class)->storePurchasePaper($purchase->company, auth()->id(), $purchase, (string) $data['kind'], $name, $mime, $bytes, $data['label'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()->title(collect($exception->errors())->flatten()->first() ?? __('The paper could not be saved.'))->danger()->send();
                    $action->halt();

                    return;
                }

                Notification::make()->title(__('Paper saved.'))->success()->send();
                $this->viewData = null;
            });
    }

    /**
     * One click moves the purchase to the next physical milestone. Only the
     * last step (Received) books stock; the earlier steps are progress marks.
     */
    protected function advanceStatusAction(): Action
    {
        return Action::make('advanceStatus')
            ->label(function (): string {
                $next = $this->getRecord()->nextStatus();

                return $next
                    ? __('Move to :status', ['status' => __(Lang::map(Purchase::STATUSES)[$next] ?? $next)])
                    : __('Move to next step');
            })
            ->icon('heroicon-o-arrow-right-circle')
            ->color(fn (): string => $this->getRecord()->nextStatus() === Purchase::STATUS_RECEIVED ? 'success' : 'primary')
            ->visible(fn (): bool => $this->getRecord()->nextStatus() !== null && PurchaseResource::canEdit($this->getRecord()))
            // At factory pickup the bank's LC or TT copy is asked for (owner 2026-12-14); not every import
            // has one, so the step may be taken without it (owner 2026-12-26), as in the app.
            ->schema([
                DatePicker::make('date')
                    ->label(__('Date'))
                    ->default(LocalTime::today())
                    // End of the day: the picker's value carries a time, which a date-only limit would refuse.
                    ->maxDate(LocalTime::now()->endOfDay())
                    ->required(),
                Textarea::make('note')
                    ->label(__('Note'))
                    ->rows(2)
                    ->maxLength(500),
            ])
            ->extraModalFooterActions(fn (): array => $this->needsBankCopy() ? [
                Action::make('addBankCopy')
                    ->label(__('Upload paper'))
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('gray')
                    ->action(fn () => $this->replaceMountedAction('uploadPaper', [
                        'kind' => app(ImportJourneyActions::class)->paymentRoute($this->getRecord()) === 'tt'
                            ? PurchaseAttachment::KIND_TT_COPY
                            : PurchaseAttachment::KIND_LC_COPY,
                    ])),
            ] : [])
            ->modalHeading(function (): string {
                $next = $this->getRecord()->nextStatus();

                $question = $this->needsBankCopy()
                    ? 'Move this purchase to :status without the LC or TT copy?'
                    : 'Move this purchase to :status?';

                return __($question, [
                    'status' => __(Lang::map(Purchase::STATUSES)[$next] ?? (string) $next),
                ]);
            })
            ->modalDescription(function (): string {
                $next = $this->getRecord()->nextStatus();

                if ($this->needsBankCopy()) {
                    return __('No LC or TT copy is saved for this purchase. Upload it first, or move on without it.');
                }

                if ($next === Purchase::STATUS_RECEIVED) {
                    $sellable = $this->getRecord()->items()->get()->groupBy('product_id')
                        ->map(fn ($lines): int => $lines->sum(fn ($line): int => $line->sellableQuantity()))
                        ->filter(fn (int $quantity): bool => $quantity > 0);

                    return __('This is the last step: stock goes up by :quantity pcs across :products products in :warehouse.', [
                        'quantity' => \App\Support\BanglaDigits::numberFormat($sellable->sum()),
                        'products' => $sellable->count(),
                        'warehouse' => $this->getRecord()->warehouse?->name ?? __('the default warehouse'),
                    ]);
                }

                return __('This records the milestone and keeps the purchase on the import timeline. No stock moves yet.');
            })
            ->modalSubmitActionLabel(fn (): string => $this->needsBankCopy() ? __('Move without LC / TT copy') : __('Move to next step'))
            ->action(function (array $data): void {
                /** @var Purchase $purchase */
                $purchase = $this->getRecord();
                $next = $purchase->nextStatus();

                if (! $next) {
                    return;
                }

                $withoutBankCopy = $this->needsBankCopy();

                try {
                    app(PurchaseWorkflowService::class)->transition($purchase, $next, $data['note'] ?? null, $data['date'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title(collect($exception->errors())->flatten()->first() ?? __('The purchase could not move to the next step.'))
                        ->danger()
                        ->send();

                    return;
                }

                if ($withoutBankCopy) {
                    app(ImportJourneyActions::class)->recordBankCopySkipped($purchase, $next);
                }

                Notification::make()
                    ->title(__('Purchase moved to :status.', ['status' => __(Lang::map(Purchase::STATUSES)[$next] ?? $next)]))
                    ->success()
                    ->send();

                $this->reloadAfterStatusChange();
            });
    }

    /**
     * Opened by pressing a finished step in "Import progress" (owner request 2026-12-26): the day it really
     * happened and its note can be corrected.
     */
    public function editStepAction(): Action
    {
        $step = fn (array $arguments): string => (string) ($arguments['step'] ?? '');

        return Action::make('editStep')
            ->visible(fn (): bool => $this->getRecord()->status !== Purchase::STATUS_CANCELLED && PurchaseResource::canEdit($this->getRecord()))
            ->modalHeading(fn (array $arguments): string => __('Edit the date: :step', [
                'step' => __(Lang::map(Purchase::STATUSES)[$step($arguments)] ?? $step($arguments)),
            ]))
            ->fillForm(fn (array $arguments): array => [
                'date' => $this->getRecord()->stepDate($step($arguments)),
                'note' => ($this->getRecord()->latestStepTransitions()[$step($arguments)] ?? null)?->note,
            ])
            ->schema([
                DatePicker::make('date')
                    ->label(__('Date'))
                    // End of the day: the picker's value carries a time, which a date-only limit would refuse.
                    ->maxDate(LocalTime::now()->endOfDay())
                    ->required(),
                Textarea::make('note')
                    ->label(__('Note'))
                    ->rows(2)
                    ->maxLength(500),
            ])
            ->modalSubmitActionLabel(__('Save changes'))
            ->action(function (array $data, array $arguments) use ($step): void {
                try {
                    app(PurchaseWorkflowService::class)->correctStep($this->getRecord(), $step($arguments), (string) $data['date'], $data['note'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title(collect($exception->errors())->flatten()->first() ?? __('The date could not be saved.'))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()->title(__('Date saved.'))->success()->send();
                // The shipments table on the page may show the day too.
                $this->reloadAfterStatusChange();
            });
    }

    /** At factory pickup with no LC or TT copy saved, the pop-up says so before the step moves (shared with the app). */
    protected function needsBankCopy(): bool
    {
        return app(ImportJourneyActions::class)->needsBankCopy($this->getRecord());
    }

    /** Cancel an open purchase; cancelled purchases remove the related stock movements. */
    protected function cancelPurchaseAction(): Action
    {
        return Action::make('cancelPurchase')
            ->label(__('Cancel purchase'))
            ->icon('heroicon-o-x-mark')
            ->color('danger')
            ->visible(fn (): bool => ! in_array($this->getRecord()->status, [Purchase::STATUS_RECEIVED, Purchase::STATUS_CANCELLED], true) && PurchaseResource::canEdit($this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading(__('Cancel this purchase?'))
            ->modalDescription(__('Cancelled purchases remove the related stock movements. Shipment records are kept for audit.'))
            ->modalSubmitActionLabel(__('Cancel purchase'))
            ->modalCancelActionLabel(__('Keep it'))
            ->action(function (): void {
                $purchase = $this->getRecord();

                try {
                    app(PurchaseWorkflowService::class)->transition($purchase, Purchase::STATUS_CANCELLED);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title(collect($exception->errors())->flatten()->first() ?? __('The purchase could not be cancelled.'))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()->title(__('Purchase cancelled.'))->success()->send();
                $this->reloadAfterStatusChange();
            });
    }

    /** The shipments table on this page follows the purchase's status (its buttons only show for a draft), so reload the page. */
    protected function reloadAfterStatusChange(): void
    {
        $this->redirect(PurchaseResource::getUrl('view', ['record' => $this->getRecord()]));
    }
}
