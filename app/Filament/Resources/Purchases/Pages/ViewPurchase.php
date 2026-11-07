<?php

namespace App\Filament\Resources\Purchases\Pages;

use App\Filament\Resources\Purchases\PurchaseResource;
use App\Filament\Resources\Purchases\Support\PurchaseDocumentActions;
use App\Filament\Resources\Purchases\Support\PurchaseViewData;
use App\Models\Purchase;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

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
            PurchaseDocumentActions::make('pi'),
            PurchaseDocumentActions::make('ci'),
            PurchaseDocumentActions::make('pl'),
            EditAction::make(),
            $this->markReceivedAction(),
            $this->cancelPurchaseAction(),
        ];
    }

    /** Same as setting Status to Received in the edit form: stock goes up when the purchase is saved as received. */
    protected function markReceivedAction(): Action
    {
        return Action::make('markReceived')
            ->label(__('Mark as received'))
            ->icon('heroicon-o-check')
            ->color('success')
            ->visible(fn (): bool => $this->getRecord()->status === 'draft' && PurchaseResource::canEdit($this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading(__('Mark this purchase as received?'))
            ->modalDescription(function (): string {
                // Only units that arrived in sellable shape reach stock (PurchaseWorkflowService::syncStockMovements()).
                $sellable = $this->getRecord()->items()->get()->groupBy('product_id')
                    ->map(fn ($lines): int => $lines->sum(fn ($line): int => $line->sellableQuantity()))
                    ->filter(fn (int $quantity): bool => $quantity > 0);

                return __('Stock goes up by :quantity pcs across :products products. Shipment records stay as read-only history.', [
                    'quantity' => number_format($sellable->sum()),
                    'products' => $sellable->count(),
                ]);
            })
            ->modalSubmitActionLabel(__('Mark as received'))
            ->action(function (): void {
                /** @var Purchase $purchase */
                $purchase = $this->getRecord();

                if ($purchase->status !== 'draft') {
                    return;
                }

                if ($purchase->items()->doesntExist()) {
                    Notification::make()->title(__('Add a supplier and at least one item first.'))->warning()->send();

                    return;
                }

                $purchase->update(['status' => 'received']);
                Notification::make()->title(__('Purchase marked as received.'))->success()->send();
                $this->reloadAfterStatusChange();
            });
    }

    /** Same as setting Status to Cancelled in the edit form: the purchase's stock movements are removed. */
    protected function cancelPurchaseAction(): Action
    {
        return Action::make('cancelPurchase')
            ->label(__('Cancel purchase'))
            ->icon('heroicon-o-x-mark')
            ->color('danger')
            ->visible(fn (): bool => $this->getRecord()->status === 'draft' && PurchaseResource::canEdit($this->getRecord()))
            ->requiresConfirmation()
            ->modalHeading(__('Cancel this purchase?'))
            ->modalDescription(__('Cancelled purchases remove the related stock movements. Shipment records are kept for audit.'))
            ->modalSubmitActionLabel(__('Cancel purchase'))
            ->modalCancelActionLabel(__('Keep it'))
            ->action(function (): void {
                $purchase = $this->getRecord();

                if ($purchase->status !== 'draft') {
                    return;
                }

                $purchase->update(['status' => 'cancelled']);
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
