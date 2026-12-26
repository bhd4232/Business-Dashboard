<?php

namespace App\Services;

use App\Ims\Warehouse\ImportTrackerSync;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseWorkflowService
{
    /**
     * Move a purchase one step along the eight-step import flow (or cancel
     * it). The Purchase model records the history row; only Received books
     * stock, through sync(). $date (Y-m-d) is the day the step really happened,
     * today when not given.
     */
    public function transition(Purchase $purchase, string $status, ?string $note = null, ?string $date = null): void
    {
        $date = $this->stepDay($date);

        if (! array_key_exists($status, Purchase::STATUSES)) {
            throw ValidationException::withMessages([
                'status' => __('Please select a valid purchase status.'),
            ]);
        }

        if (! $purchase->canTransitionTo($status)) {
            throw ValidationException::withMessages([
                'status' => __('A purchase cannot move from :from to :to.', [
                    'from' => __(Purchase::STATUSES[$purchase->status] ?? $purchase->status),
                    'to' => __(Purchase::STATUSES[$status] ?? $status),
                ]),
            ]);
        }

        if ($status === Purchase::STATUS_RECEIVED && $purchase->items()->doesntExist()) {
            throw ValidationException::withMessages([
                'status' => __('Add at least one item before receiving the purchase.'),
            ]);
        }

        $purchase->warehouse_id ??= Warehouse::defaultIdForCompany((int) $purchase->company_id);

        $purchase->statusTransitionNote = $note;
        $purchase->statusTransitionSource = 'workflow';
        $purchase->statusTransitionDate = $date;
        $purchase->update(['status' => $status]);

        // One tap keeps the LC stage, the shipment and the container in step (owner 2026-12-10).
        app(ImportTrackerSync::class)->afterPurchaseStep($purchase, $date);
    }

    /**
     * Correct the day, and the note, of a step that is already done (owner request 2026-12-26): a step entered
     * late carries the day it was typed in. The step itself does not move; what it had filled in on the
     * shipment or container moves with the day, and the audit log keeps the old values.
     */
    public function correctStep(Purchase $purchase, string $step, string $date, ?string $note = null): void
    {
        $date = $this->stepDay($date);

        if (! $purchase->hasReachedStep($step)) {
            throw ValidationException::withMessages([
                'status' => __('Only a finished step can be changed.'),
            ]);
        }

        DB::transaction(function () use ($purchase, $step, $date, $note): void {
            $transition = $purchase->statusTransitions()->where('to_status', $step)->latest('id')->first();
            $before = [
                'step' => $step,
                'date' => $transition?->happenedAt()?->toDateString(),
                'note' => $transition?->note,
            ];

            if ($transition !== null) {
                $transition->update(['happened_on' => $date, 'note' => $note]);
            } else {
                $purchase->statusTransitions()->create([
                    'company_id' => $purchase->company_id,
                    'changed_by' => Auth::id(),
                    'from_status' => null,
                    'to_status' => $step,
                    'happened_on' => $date,
                    'source' => 'workflow',
                    'note' => $note,
                ]);
            }

            $purchase->unsetRelation('statusTransitions');

            if ($before['date'] !== null) {
                app(ImportTrackerSync::class)->afterStepDayCorrected($purchase, $step, $before['date'], $date);
            }

            app(AuditLogService::class)->record('purchase.step_date_changed', $purchase, $before, ['step' => $step, 'date' => $date, 'note' => $note]);
        });
    }

    /** The day a step happened (Y-m-d): today when not given, never after today. */
    protected function stepDay(?string $date): string
    {
        $date = filled($date) ? Carbon::parse($date)->toDateString() : LocalTime::today();

        if ($date > LocalTime::today()) {
            throw ValidationException::withMessages([
                'date' => __('The date cannot be after today.'),
            ]);
        }

        return $date;
    }

    /**
     * "The goods are here" from the app's Manager portal (the web Trade "Goods arrived",
     * owner 2026-12-11): the purchase walks every step left on its path up to Received,
     * each one through transition(), so the history, the LC stage, the shipment and the
     * container move along and Received books the stock. All or nothing.
     */
    public function receiveNow(Purchase $purchase, ?string $note = null): void
    {
        if (in_array($purchase->status, [Purchase::STATUS_RECEIVED, Purchase::STATUS_CANCELLED], true)) {
            throw ValidationException::withMessages([
                'status' => __('A purchase cannot move from :from to :to.', [
                    'from' => __(Purchase::STATUSES[$purchase->status] ?? $purchase->status),
                    'to' => __(Purchase::STATUSES[Purchase::STATUS_RECEIVED]),
                ]),
            ]);
        }

        if ($purchase->items()->doesntExist()) {
            throw ValidationException::withMessages([
                'status' => __('Add at least one item before receiving the purchase.'),
            ]);
        }

        DB::transaction(function () use ($purchase, $note): void {
            $steps = 0;

            while ($purchase->status !== Purchase::STATUS_RECEIVED && ($next = $purchase->nextStatus()) !== null && $steps++ < count(Purchase::STATUSES)) {
                $this->transition($purchase, $next, $note);
            }
        });
    }

    /**
     * Sea or air (owner decision 2026-12-10). Only before the goods leave China, because the
     * two paths differ from the third step on.
     */
    public function changeTransportMode(Purchase $purchase, string $mode): void
    {
        if (! array_key_exists($mode, Purchase::TRANSPORT_MODES)) {
            throw ValidationException::withMessages([
                'transport_mode' => __('Please choose sea or air.'),
            ]);
        }

        if ($purchase->transport_mode === $mode) {
            return;
        }

        if (! $purchase->canChangeTransportMode()) {
            throw ValidationException::withMessages([
                'transport_mode' => __('Sea or air can only be changed before the goods leave China.'),
            ]);
        }

        $purchase->update(['transport_mode' => $mode]);
    }

    public function sync(Purchase $purchase): void
    {
        if (! $purchase->exists) {
            return;
        }

        // A purchase in Trash puts no goods in stock: anything that saves it meanwhile (a voucher
        // changing its paid amount, say) must not bring the movements back. Restore does.
        if ($purchase->trashed()) {
            $this->deleteStockMovements($purchase);
            $this->syncSupplierBalance($purchase);

            return;
        }

        $items = $purchase->items()->with('product')->get();
        $subtotal = $items->sum(fn (PurchaseItem $item): float => (int) $item->quantity * (float) $item->unit_cost);
        $total = max($subtotal + $purchase->chinaToBdCostTotal() - (float) $purchase->discount + (float) $purchase->vat, 0);
        $due = max($total - (float) $purchase->paid_amount, 0);

        if ($purchase->subtotal != $subtotal || $purchase->total_amount != $total || $purchase->due_amount != $due) {
            $purchase->forceFill([
                'subtotal' => $subtotal,
                'total_amount' => $total,
                'due_amount' => $due,
            ])->saveQuietly();
        }

        $this->syncLandedCosts($purchase, $items);

        if ($purchase->status === 'received') {
            $this->syncStockMovements($purchase, $items);
        } else {
            $this->deleteStockMovements($purchase);
        }

        $this->syncSupplierBalance($purchase);
    }

    /**
     * Fills the given trade document's number/date only when blank, derived
     * from the purchase number (e.g. "PUR-...-XXXXX-PI"), then saves quietly.
     * An existing value (already generated, or entered manually) is left
     * untouched — Generate is a one-way default-fill, never an overwrite.
     */
    public function ensureDocumentNumber(Purchase $purchase, string $type): void
    {
        $numberColumn = "{$type}_number";
        $dateColumn = "{$type}_date";

        if (filled($purchase->{$numberColumn}) && filled($purchase->{$dateColumn})) {
            return;
        }

        $purchase->forceFill([
            $numberColumn => $purchase->{$numberColumn} ?: $purchase->purchase_number.'-'.strtoupper($type),
            $dateColumn => $purchase->{$dateColumn} ?: now()->toDateString(),
        ])->saveQuietly();
    }

    public function syncPreviousSupplierBalance(Purchase $purchase): void
    {
        if ($purchase->wasChanged('supplier_id')) {
            Supplier::withTrashed()->find($purchase->getOriginal('supplier_id'))?->syncCurrentBalance();
        }
    }

    public function syncSupplierBalance(Purchase $purchase): void
    {
        $purchase->supplier?->syncCurrentBalance();
    }

    public function deleteStockMovements(Purchase $purchase): void
    {
        StockMovement::query()
            ->where('type', 'purchase')
            ->where('reference_type', Purchase::class)
            ->where('reference_id', $purchase->getKey())
            ->get()
            ->each
            ->delete();
    }

    public function syncLandedCosts(Purchase $purchase, Collection $items): void
    {
        $extraCostTotal = $purchase->chinaToBdCostTotal();
        $subtotal = $items->sum(fn (PurchaseItem $item): float => (float) $item->subtotal);
        $remainingAllocatedCost = round($extraCostTotal, 2);
        $lastItemKey = $items->keys()->last();

        foreach ($items as $key => $item) {
            $allocatedCost = 0.0;

            if ($subtotal > 0 && $extraCostTotal > 0) {
                $allocatedCost = $key === $lastItemKey
                    ? $remainingAllocatedCost
                    : round($extraCostTotal * ((float) $item->subtotal / $subtotal), 2);
            }

            $remainingAllocatedCost = round($remainingAllocatedCost - $allocatedCost, 2);
            $quantity = max((int) $item->quantity, 1);
            $landedUnitCost = round(((float) $item->subtotal + $allocatedCost) / $quantity, 2);

            if (
                (float) $item->allocated_cost !== $allocatedCost ||
                (float) $item->landed_unit_cost !== $landedUnitCost
            ) {
                $item->forceFill([
                    'allocated_cost' => $allocatedCost,
                    'landed_unit_cost' => $landedUnitCost,
                ])->saveQuietly();
            }
        }
    }

    protected function syncStockMovements(Purchase $purchase, Collection $items): void
    {
        // Only units that arrived in sellable shape reach stock: short and
        // damaged units stay on the supplier report as a loss. A product whose
        // every unit was lost has no movement (a movement must be > 0).
        $quantitiesByProduct = $items
            ->groupBy('product_id')
            ->map(fn ($productItems): int => $productItems->sum(fn (PurchaseItem $item): int => $item->sellableQuantity()))
            ->filter(fn (int $quantity): bool => $quantity > 0);

        $warehouseId = $purchase->warehouse_id
            ?: Warehouse::defaultIdForCompany((int) $purchase->company_id);

        foreach ($quantitiesByProduct as $productId => $quantity) {
            StockMovement::query()->updateOrCreate(
                [
                    'product_id' => $productId,
                    'type' => 'purchase',
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->getKey(),
                ],
                [
                    'company_id' => $purchase->company_id,
                    'warehouse_id' => $warehouseId,
                    'quantity' => $quantity,
                    'note' => "Purchase {$purchase->purchase_number}",
                ],
            );
        }

        StockMovement::query()
            ->where('type', 'purchase')
            ->where('reference_type', Purchase::class)
            ->where('reference_id', $purchase->getKey())
            ->whereNotIn('product_id', $quantitiesByProduct->keys()->all())
            ->get()
            ->each
            ->delete();

        if ($purchase->update_cost_price) {
            $items->each(function (PurchaseItem $item): void {
                $item->product?->update(['cost_price' => $item->landed_unit_cost ?: $item->unit_cost]);
            });
        }

        // A product imported from a supplier link is Upcoming/pre-order until
        // its purchase arrives. Once received stock exists it becomes a normal
        // available product; a still-empty one waits for another receipt.
        Product::query()
            ->withoutGlobalScopes()
            ->where('company_id', $purchase->company_id)
            ->where('awaiting_purchase_id', $purchase->getKey())
            ->get()
            ->each(function (Product $product): void {
                if ((int) $product->stock <= 0) {
                    return;
                }

                $product->forceFill([
                    'status' => Product::STATUS_AVAILABLE,
                    'is_preorder' => false,
                    'is_active' => true,
                    'awaiting_purchase_id' => null,
                ])->saveQuietly();
            });
    }
}
