<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\Orders\Actions\ChangeOrderWorkflowAction;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\Concerns\HandlesStockShortages;
use App\Filament\Resources\Orders\Pages\Concerns\ReportsStockErrors;
use App\Filament\Resources\Orders\Pages\Concerns\SummarisesOrderForm;
use App\Filament\Resources\Orders\Schemas\OrderInfolist;
use App\Models\CourierProvider;
use App\Models\Order;
use App\Services\CourierService;
use App\Services\OrderPaidAmountService;
use App\Services\ResellerOrderAssignmentService;
use App\Services\ResellerOwnCourierService;
use App\Support\MoneyFormatter;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class EditOrder extends EditRecord
{
    use HandlesStockShortages;
    use HasStickyHeaderFormActions;
    use ReportsStockErrors;
    use SummarisesOrderForm;

    protected static string $resource = OrderResource::class;

    /** See CreateOrder: a rejected stock movement must not leave a half-saved order. */
    protected ?bool $hasDatabaseTransactions = true;

    /**
     * The advance the form showed when it was opened (or last refreshed). Only a value that differs from this was
     * typed by staff; an untouched, possibly stale copy must never undo a payment added from Payments History meanwhile.
     */
    public float $loadedPaidAmount = 0.0;

    /** Puts the parcel recorded by hand on the form (the fields are not columns of the order). */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $booking = $this->getRecord()->latestCourierBooking;

        if ($booking?->provider?->driver === CourierProvider::DRIVER_MANUAL) {
            $data['manual_courier_provider_id'] = $booking->courier_provider_id;
            $data['manual_parcel_id'] = $booking->provider_reference;
            $data['manual_tracking_id'] = $booking->tracking_id;
            $data['manual_tracking_link'] = $booking->tracking_link;
        }

        return $data;
    }

    protected function afterFill(): void
    {
        $this->loadedPaidAmount = (float) ($this->data['paid_amount'] ?? 0);
    }

    /** The reseller the order had before this save, to see whether the edit changed it. */
    protected mixed $resellerBeforeSave = null;

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        $this->runReportingStockErrors(fn () => parent::save($shouldRedirect, $shouldSendSavedNotification));
    }

    /**
     * Raising a quantity or adding an item on a confirmed order takes more
     * stock: show the "Not enough stock" popup when it is short.
     */
    protected function beforeSave(): void
    {
        $this->resellerBeforeSave = $this->record->reseller_customer_id;
        $this->haltWhenStockIsShort();
        $this->haltWhenHeldCostIsNotCovered();
    }

    /**
     * Staff change the items (or the delivery charge) of a cash-on-delivery reseller order whose store cost is held
     * from the reseller's balance: the held amount follows the change after the save, so a change the balance cannot
     * carry is refused here, before anything is saved (owner request 2026-11-18).
     */
    protected function haltWhenHeldCostIsNotCovered(): void
    {
        $order = $this->record;
        $courier = app(ResellerOwnCourierService::class);

        if (! $order->reseller_customer_id || $order->isResellerPrepaid() || ! $courier->hasOpenCostVoucher($order)) {
            return;
        }

        $newCost = app(ResellerOrderAssignmentService::class)->projectedStoreCost((array) ($this->data['items'] ?? []), (float) ($this->data['shipping_fee'] ?? 0), (int) $order->reseller_customer_id);
        $short = $courier->heldCostShortfall($order, $newCost);

        if ($short === null) {
            return;
        }

        Notification::make()
            ->danger()
            ->persistent()
            ->title(__('The reseller\'s balance does not cover this change'))
            ->body(__('The store cost of this order is held from the reseller\'s balance. This change costs :need more, but the balance has only :have (deposit and earnings together). Lower the change or ask the reseller to add to their deposit.', [
                'need' => MoneyFormatter::number($short['need']),
                'have' => MoneyFormatter::number($short['have']),
            ]))
            ->send();

        $this->halt();
    }

    /** After the save: the cost held from the reseller's balance follows the order as it is now. */
    protected function resettleHeldCost(): void
    {
        $order = $this->record->refresh();

        try {
            app(ResellerOwnCourierService::class)->resettleHeldCost($order);
        } catch (ValidationException $exception) {
            // Checked before the save, so this is only a balance that changed in between: say so, never stay silent.
            Notification::make()
                ->danger()
                ->persistent()
                ->title(__('The reseller\'s balance does not cover this change'))
                ->body(collect($exception->errors())->flatten()->implode(' '))
                ->send();
        }
    }

    /**
     * Items, discount or payments changed on an order whose parcel is already booked: the courier still has the old
     * amount to collect, so say so right after the save instead of leaving it to be noticed at the doorstep.
     */
    protected function afterSave(): void
    {
        $this->applyAdvanceChange();
        $this->recordManualParcel();
        // Staff can give the order to a reseller, move it to another or take it back (owner request 2026-11-05).
        app(ResellerOrderAssignmentService::class)->applyEdit($this->record, $this->resellerBeforeSave);
        $this->resettleHeldCost();

        $this->record->refresh();
        $mismatch = app(CourierService::class)->codMismatch($this->record);

        if ($mismatch === null) {
            return;
        }

        Notification::make()
            ->warning()
            ->persistent()
            ->title(__('The courier still has the old amount'))
            ->body(OrderInfolist::codMismatchMessage($this->record))
            ->send();
    }

    /**
     * Staff typed a new Advance / paid amount: the Payments History is changed to match (see OrderPaidAmountService),
     * which also moves the money accounts, the due amount and the customer's balance.
     */
    protected function applyAdvanceChange(): void
    {
        $typed = (float) ($this->data['paid_amount'] ?? 0);

        if (round($typed, 2) === round($this->loadedPaidAmount, 2)) {
            return;
        }

        $change = app(OrderPaidAmountService::class)->set(
            $this->record,
            $typed,
            filled($this->data['payment_account_id'] ?? null) ? (int) $this->data['payment_account_id'] : null,
        );

        $this->record->refresh();
        $this->refreshFormData(['paid_amount', 'due_amount']);
        $this->loadedPaidAmount = (float) ($this->data['paid_amount'] ?? 0);
        $this->data['payment_account_id'] = null;
        $this->dispatch('order-payment-updated');

        if ($change !== 0.0) {
            Notification::make()
                ->success()
                ->title($change > 0
                    ? __('Payment of :amount added to Payments History', ['amount' => \App\Support\BanglaDigits::numberFormat($change, 2)])
                    : __('Payments History lowered by :amount', ['amount' => \App\Support\BanglaDigits::numberFormat(abs($change), 2)]))
                ->send();
        }
    }

    /** Saves the Parcel ID / Tracking ID / tracking link staff typed for a parcel booked by hand at the courier. */
    protected function recordManualParcel(): void
    {
        if (! array_key_exists('manual_parcel_id', $this->data ?? [])) {
            return;
        }

        try {
            app(CourierService::class)->recordManualParcel($this->record, [
                'courier_provider_id' => $this->data['manual_courier_provider_id'] ?? null,
                'parcel_id' => $this->data['manual_parcel_id'] ?? null,
                'tracking_id' => $this->data['manual_tracking_id'] ?? null,
                'tracking_link' => $this->data['manual_tracking_link'] ?? null,
            ]);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(__('The parcel details were not saved'))->body(collect($exception->errors())->flatten()->implode(' '))->send();
        }
    }

    protected function submitAfterAddingStock(): void
    {
        $this->save();
    }

    /** The phone footer row (a wide screen keeps Save in the page header): Save and Cancel. */
    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()->label(__('Save changes')),
            $this->getCancelFormAction(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
            ChangeOrderWorkflowAction::make(),
            ViewAction::make(),
            // A returned or refunded order is never trashed (owner decision 2026-10-15).
            DeleteAction::make()
                ->modalDescription(__('This order will be moved to Trash. You can restore it, or delete it permanently, from the Trash button on the Orders list. Its stock and customer balance effects are released until it is restored.'))
                ->visible(fn (): bool => $this->getRecord()->canBeMovedToTrash())
                // Paid from the reseller's balance: say why, instead of a button that is not there.
                ->authorize(fn (): bool => Auth::user()?->canDeleteSensitiveRecords() ?? false)
                ->before(function (DeleteAction $action): void {
                    if ($this->getRecord()->holdsResellerBalance()) {
                        Notification::make()->danger()->persistent()->title(__('Not deleted'))->body(Order::resellerBalanceTrashMessage())->send();
                        $action->halt();
                    }
                }),
        ];
    }

    /**
     * PaymentsRelationManager dispatches this after every add/edit/delete of
     * a payment row, so the form's paid_amount/due_amount (dehydrated(false)
     * on this page — see OrderForm) pick up the ledger-recalculated values
     * right away instead of only on the next full page load.
     */
    #[On('order-payment-updated')]
    public function refreshPaymentTotals(): void
    {
        $this->refreshFormData(['paid_amount', 'due_amount']);
        $this->loadedPaidAmount = (float) ($this->data['paid_amount'] ?? 0);
    }
}
