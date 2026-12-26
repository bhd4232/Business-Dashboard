<?php

namespace App\Filament\Resources\Purchases\Support;

use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Trade\Resources\LcFiles\LcFileResource;
use App\Models\Purchase;
use App\Models\PurchaseAttachment;
use App\Models\PurchaseItem;
use App\Support\MoneyFormatter;
use App\Support\PhoneLinks;
use App\Support\Lang;

/**
 * Everything the redesigned Purchase page draws (owner request 2026-11-05), worked out once so the phone and
 * wide-screen blocks (`resources/views/filament/purchases/*.blade.php`) show the same numbers. Read-only: it never
 * changes the purchase; the page's own actions do that.
 */
class PurchaseViewData
{
    /** @var array<string, string> */
    public const DOCUMENTS = ['lc' => 'LC', 'pi' => 'PI', 'ci' => 'CI', 'pl' => 'PL'];

    /**
     * @return array<string, mixed>
     */
    public static function for(Purchase $purchase): array
    {
        $purchase->loadMissing(['supplier', 'warehouse', 'items.product', 'lcFile', 'statusTransitions.changedBy']);

        $money = fn ($amount): string => MoneyFormatter::screenCurrency($amount, 'BDT');
        $status = (string) $purchase->status;
        $isDraft = $status === 'draft';
        $flowIndex = array_search($status, $purchase->flow(), true);
        $nextStatus = $purchase->nextStatus();
        $flow = collect($purchase->flow())->map(function (string $step, int $index) use ($purchase, $status, $flowIndex): array {
            $state = match (true) {
                $status === $step => 'current',
                $flowIndex !== false && $index < $flowIndex => 'done',
                default => 'pending',
            };

            return [
                'status' => $step,
                'label' => __(Lang::map(Purchase::STATUSES)[$step] ?? str($step)->headline()->toString()),
                'state' => $state,
                'date' => ($day = $purchase->stepDate($step)) !== null ? \App\Support\LocalTime::date(\Illuminate\Support\Carbon::parse($day)) : null,
            ];
        })->values()->all();

        $items = $purchase->items->map(fn (PurchaseItem $item): array => [
            'name' => $item->product?->name ?? __('Product'),
            'sku' => $item->product?->sku,
            'quantity' => (int) $item->quantity,
            'short' => (int) $item->short_quantity,
            'damaged' => (int) $item->damaged_quantity,
            'unit' => $money($item->unit_cost),
            'subtotal' => $money($item->subtotal),
            'allocated' => $money($item->allocated_cost),
            'landed' => $money($item->landed_unit_cost),
        ])->all();

        $costs = [];

        foreach (Purchase::CHINA_TO_BD_COST_FIELDS as $field => $label) {
            if ((float) $purchase->{$field} > 0) {
                $costs[] = ['label' => __($label), 'amount' => $money($purchase->{$field})];
            }
        }

        foreach ($purchase->custom_costs ?? [] as $cost) {
            if (filled($cost['label'] ?? null) || (float) ($cost['amount'] ?? 0) > 0) {
                $costs[] = ['label' => (string) ($cost['label'] ?? __('Custom cost')), 'amount' => $money($cost['amount'] ?? 0)];
            }
        }

        $productNames = $purchase->items->mapWithKeys(fn (PurchaseItem $item): array => [$item->product_id => $item->product?->name])->all();

        $afterCosts = collect($purchase->product_costs ?? [])
            ->filter(fn ($cost): bool => is_array($cost) && (float) ($cost['amount'] ?? 0) > 0)
            ->map(fn (array $cost): array => [
                'product' => $productNames[$cost['product_id'] ?? null] ?? __('Product'),
                'label' => (string) ($cost['label'] ?? ''),
                'amount' => $money($cost['amount']),
            ])->values()->all();

        $total = (float) $purchase->total_amount;
        $paid = (float) $purchase->paid_amount;

        $documents = [];

        foreach (self::DOCUMENTS as $key => $label) {
            $number = $purchase->{"{$key}_number"};
            $date = $purchase->{"{$key}_date"};
            $documents[$key] = [
                'label' => $label,
                'set' => filled($number),
                'number' => filled($number) ? (string) $number : null,
                'date' => $date?->localFormat('d M Y'),
            ];
        }

        $trade = array_filter([
            __('Shipped by') => __(Purchase::TRANSPORT_MODES[$purchase->transport_mode ?: Purchase::MODE_SEA] ?? 'By sea'),
            __('Delivery terms') => $purchase->delivery_terms,
            __('Country of origin') => $purchase->country_of_origin,
            __('Port of loading') => $purchase->port_of_loading,
            __('Port of discharge') => $purchase->port_of_discharge,
            __('Payment method') => $purchase->payment_method_summary,
            __('Freight (USD)') => filled($purchase->freight_usd) && (float) $purchase->freight_usd > 0 ? '$'.MoneyFormatter::screenNumber($purchase->freight_usd) : null,
            __('Exchange rate') => filled($purchase->exchange_rate) && (float) $purchase->exchange_rate > 0 ? MoneyFormatter::screenNumber($purchase->exchange_rate, 4).' BDT / USD' : null,
        ], fn ($value): bool => filled($value));
        $trade[__('Update product cost price')] = $purchase->update_cost_price ? __('Yes') : __('No');

        $supplier = $purchase->supplier;
        $supplierName = $supplier?->name ?? '—';
        $words = preg_split('/\s+/', trim($supplierName)) ?: [];
        $initials = mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1).(count($words) > 1 ? mb_substr($words[1], 0, 1) : ''));

        $lcUrl = null;

        if ($purchase->lcFile && LcFileResource::canAccess()) {
            $lcUrl = LcFileResource::getUrl('view', ['record' => $purchase->lcFile], panel: 'trade');
        }

        // The journey's papers (owner 2026-12-10): LC / TT copy, factory documents, other.
        $papers = $purchase->attachments()->with('uploader:id,name')->latest('id')->get()
            ->map(fn (PurchaseAttachment $paper): array => [
                'kind' => PurchaseAttachment::kindLabel($paper->kind),
                'name' => $paper->label ?: $paper->filename,
                'url' => route('purchases.papers', ['purchase' => $purchase, 'attachment' => $paper->getKey()]),
                'by' => $paper->uploader?->name,
                'date' => $paper->created_at?->localFormat('d M Y'),
                'fromEmail' => $paper->email_attachment_id !== null,
            ])->all();

        return [
            'papers' => $papers,
            'number' => $purchase->purchase_number,
            'date' => \App\Support\LocalTime::date($purchase->purchase_date),
            'status' => $status,
            'statusLabel' => __(Lang::map(Purchase::STATUSES)[$status] ?? str($status)->headline()->toString()),
            'statusTone' => match ($status) {
                'received' => 'ok',
                'cancelled' => 'bad',
                default => '',
            },
            'isDraft' => $isDraft,
            'flow' => $flow,
            'nextStatus' => $nextStatus,
            'nextStatusLabel' => $nextStatus ? __(Lang::map(Purchase::STATUSES)[$nextStatus] ?? str($nextStatus)->headline()->toString()) : null,
            'canAdvance' => $nextStatus !== null,
            'warehouse' => $purchase->warehouse?->name,
            'history' => $purchase->statusTransitions
                // By the day each step happened, so a corrected or later-added day sits where it belongs.
                ->sortBy(fn ($transition): array => [$transition->happenedAt()?->getTimestamp() ?? 0, $transition->getKey()])
                ->map(fn ($transition): array => [
                    'from' => $transition->from_status ? __(Lang::map(Purchase::STATUSES)[$transition->from_status] ?? $transition->from_status) : null,
                    'to' => __(Lang::map(Purchase::STATUSES)[$transition->to_status] ?? $transition->to_status),
                    'when' => $transition->isBackDated()
                        ? \App\Support\LocalTime::date($transition->happenedAt())
                        : \App\Support\LocalTime::dateTime($transition->created_at),
                    'by' => $transition->changedBy?->name,
                    'note' => $transition->note,
                ])->values()->all(),
            'supplier' => [
                'name' => $supplierName,
                'initials' => $initials,
                'phone' => $supplier?->phone,
                'tel' => PhoneLinks::telUrl($supplier?->phone),
                'url' => $supplier ? SupplierResource::getUrl('view', ['record' => $supplier]) : null,
            ],
            'items' => $items,
            'itemCount' => count($items),
            'qtyTotal' => (int) $purchase->items->sum('quantity'),
            'subtotal' => $money($purchase->subtotal),
            'chinaTotal' => $money($purchase->chinaToBdCostTotal()),
            'hasChina' => $costs !== [],
            'landedTotal' => $money($purchase->landedCostTotal()),
            'discount' => $money($purchase->discount),
            'vat' => $money($purchase->vat),
            'total' => $money($total),
            'paid' => $money($paid),
            'due' => $money($purchase->due_amount),
            'paidPercent' => $total > 0 ? (int) max(0, min(100, round($paid / $total * 100))) : 0,
            'costs' => $costs,
            'afterCosts' => $afterCosts,
            'documents' => $documents,
            'canCommercial' => $purchase->hasShippingDetailsForDocuments(),
            'lcUrl' => $lcUrl,
            'trade' => $trade,
            'note' => filled($purchase->note) ? (string) $purchase->note : null,
        ];
    }
}
