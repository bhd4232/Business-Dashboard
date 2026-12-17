<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

/**
 * "Goods in" (মাল এলো) of the Trade Portal: the short new purchase — supplier, date, LC no.,
 * note and the items with quantity and buying price — and the supplier typed in on the spot.
 * The web page (GoodsInResource / CreateGoodsIn) and the app's Manager portal
 * (OfficeTradeImportController) both save through here, so they cannot drift
 * (docs/mobile-app/MANAGER-PORTAL-PLAN.md §3 Imports).
 */
class TradeGoodsInService
{
    public function __construct(protected PurchaseWorkflowService $workflow) {}

    /**
     * The web form's save (CreateGoodsIn): the purchase as a draft with its items, then
     * received at once when "The goods are already in the shop" is on.
     *
     * @param  array<string, mixed>  $data  supplier_id, purchase_date, lc_number, note, arrived, items[product_id, quantity, unit_cost]
     */
    public function create(array $data): Purchase
    {
        return DB::transaction(function () use ($data): Purchase {
            $purchase = $this->draft($data);

            if (! empty($data['arrived'])) {
                $purchase->update(['status' => 'received']);
            }

            return $purchase->refresh();
        });
    }

    /**
     * The same purchase from the app: "already in the shop" walks it to Received through
     * PurchaseWorkflowService::receiveNow(), so the trackers move with it (plan §3: the app
     * never sets the status by hand).
     *
     * @param  array<string, mixed>  $data
     */
    public function createThroughJourney(array $data): Purchase
    {
        return DB::transaction(function () use ($data): Purchase {
            $purchase = $this->draft($data);

            if (! empty($data['arrived'])) {
                $this->workflow->receiveNow($purchase, __('Goods arrived'));
            }

            return $purchase->refresh();
        });
    }

    /** "+ Supplier" inside the form: a supplier with only its name, as the web's quick add. */
    public function addSupplier(string $name): Supplier
    {
        return Supplier::query()->create(['name' => trim($name)]);
    }

    /** "Machine × 2, CAM × 10": the goods of a purchase as the web list shows them. */
    public function goodsText(Purchase $purchase): string
    {
        return $purchase->items->map(fn ($item): string => ($item->product?->name ?? '—').' × '.(int) $item->quantity)->implode(', ');
    }

    /** @param  array<string, mixed>  $data */
    protected function draft(array $data): Purchase
    {
        $purchase = Purchase::query()->create([
            'supplier_id' => $data['supplier_id'],
            'purchase_date' => $data['purchase_date'],
            'lc_number' => filled($data['lc_number'] ?? null) ? $data['lc_number'] : null,
            'note' => $data['note'] ?? null,
            'status' => 'draft',
            'paid_amount' => 0,
        ]);

        foreach ($data['items'] ?? [] as $item) {
            $purchase->items()->create([
                'product_id' => $item['product_id'],
                'quantity' => (int) $item['quantity'],
                'unit_cost' => (float) $item['unit_cost'],
            ]);
        }

        return $purchase;
    }
}
