<?php

namespace App\Filament\Resources\Orders\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Support\MoneyFormatter;
use Carbon\Carbon;
use Filament\Schemas\Schema;
use Throwable;
use App\Support\Lang;

/**
 * What the new-order and edit-order pages draw about the form so far (owner request 2026-11-05, redesign): the top
 * card, the item count under the item cards and the live summary in the Payment card.
 *
 * Reads the raw form state (the page's `$data`), never the database, so it works before anything is saved. The numbers
 * follow the form's own totals (`OrderForm::setOrderTotals()`): quantity × unit price per line, minus discount, plus VAT,
 * shipping and packaging, never below 0; due = total − the advance typed.
 */
class OrderFormData
{
    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function summary(array $state): array
    {
        $lines = collect($state['items'] ?? [])
            ->filter(fn ($item): bool => is_array($item) && filled($item['product_id'] ?? null))
            ->values();

        $pieces = (int) $lines->sum(fn (array $item): int => (int) ($item['quantity'] ?? 0));
        $subtotal = (float) $lines->sum(fn (array $item): float => (int) ($item['quantity'] ?? 0) * (float) ($item['unit_price'] ?? 0));
        $discount = (float) ($state['discount'] ?? 0);
        $vat = (float) ($state['vat'] ?? 0);
        $shipping = (float) ($state['shipping_fee'] ?? 0);
        $packaging = (float) ($state['packaging_fee'] ?? 0);
        $paid = (float) ($state['paid_amount'] ?? 0);
        $total = max($subtotal - $discount + $vat + $shipping + $packaging, 0);
        $due = max($total - $paid, 0);

        $money = fn ($amount): string => MoneyFormatter::screenCurrency($amount, 'BDT');

        return [
            'number' => (string) ($state['order_number'] ?? ''),
            'date' => self::date($state['order_date'] ?? null),
            'customer' => self::customerName($state['customer_id'] ?? null),
            'status' => (string) ($state['status'] ?? 'draft'),
            'itemCount' => $lines->count(),
            'pieces' => $pieces,
            'subtotal' => $money($subtotal),
            'discount' => $money($discount),
            'discountRaw' => $discount,
            'vat' => $money($vat),
            'vatRaw' => $vat,
            'shipping' => $money($shipping),
            'packaging' => $money($packaging),
            'packagingRaw' => $packaging,
            'total' => $money($total),
            'totalRaw' => $total,
            'paid' => $money($paid),
            'paidRaw' => $paid,
            'due' => $money($due),
            'dueRaw' => $due,
            'paidPercent' => $total > 0 ? (int) min(100, round($paid / $total * 100)) : 0,
        ];
    }

    /**
     * The summary for a view drawn inside the order form: the create / edit pages answer with `formSummary()`; any other
     * host is read from the form's own state.
     *
     * @return array<string, mixed>
     */
    public static function forForm(object $livewire, Schema $schema): array
    {
        return method_exists($livewire, 'formSummary')
            ? $livewire->formSummary()
            : self::summary($schema->getRawState());
    }

    /** Title of an item card: product name and SKU, plus the chosen variation. */
    public static function itemTitle(mixed $productId, ?string $variantLabel = null): string
    {
        $product = filled($productId) ? Product::query()->find($productId) : null;

        if (! $product) {
            return __('Product');
        }

        $title = $product->sku ? "{$product->name} · {$product->sku}" : (string) $product->name;

        return filled($variantLabel) ? "{$title} · {$variantLabel}" : $title;
    }

    /**
     * The label of the order's status in the top card, and the colour of its chip.
     *
     * @return array{0: string, 1: string}
     */
    public static function statusChip(string $status): array
    {
        $tone = match ($status) {
            Order::STATUS_COMPLETED => 'ok',
            Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED => 'bad',
            default => 'warn',
        };

        return [__(Lang::map(Order::STATUSES)[$status] ?? ucfirst(str_replace('_', ' ', $status))), $tone];
    }

    private static function customerName(mixed $customerId): ?string
    {
        if (blank($customerId)) {
            return null;
        }

        return Customer::query()->find($customerId)?->name;
    }

    private static function date(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return Carbon::parse($value)->localFormat('d M Y');
        } catch (Throwable) {
            return (string) $value;
        }
    }
}
