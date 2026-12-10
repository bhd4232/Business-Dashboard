<?php

namespace App\Filament\Resources\Purchases\Support;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\MoneyFormatter;
use Carbon\Carbon;
use Throwable;

/**
 * What the "Create purchase" steps show about the form so far (owner request 2026-11-05, Option B).
 *
 * Reads the raw form state of the wizard (the page's `$data`), never the database, so it works before anything is saved.
 * The numbers follow the same rules as the form's own totals (`PurchaseForm::setPurchaseTotals()`): items = quantity ×
 * unit cost, the China-to-BD and custom costs are added to the goods, then discount is taken off and VAT added.
 */
class PurchaseWizardData
{
    /** Fields CI and PL cannot be printed without (see the Trade Documents section of the form). */
    public const CI_PL_FIELDS = [
        'delivery_terms' => 'Delivery Terms',
        'port_of_loading' => 'Port of Loading',
        'port_of_discharge' => 'Port of Discharge',
    ];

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
        $subtotal = (float) $lines->sum(fn (array $item): float => (int) ($item['quantity'] ?? 0) * (float) ($item['unit_cost'] ?? 0));

        $costLines = 0;
        $costTotal = 0.0;

        foreach (array_keys(Purchase::CHINA_TO_BD_COST_FIELDS) as $field) {
            $amount = (float) ($state[$field] ?? 0);

            if ($amount > 0) {
                $costLines++;
                $costTotal += $amount;
            }
        }

        foreach ($state['custom_costs'] ?? [] as $cost) {
            $amount = (float) ($cost['amount'] ?? 0);

            if (is_array($cost) && $amount > 0) {
                $costLines++;
                $costTotal += $amount;
            }
        }

        $discount = (float) ($state['discount'] ?? 0);
        $vat = (float) ($state['vat'] ?? 0);
        $paid = (float) ($state['paid_amount'] ?? 0);
        $total = max($subtotal + $costTotal - $discount + $vat, 0);
        $due = max($total - $paid, 0);

        $missing = collect(self::CI_PL_FIELDS)
            ->reject(fn (string $label, string $field): bool => filled($state[$field] ?? null))
            ->map(fn (string $label): string => __($label))
            ->values()
            ->all();

        $money = fn ($amount): string => MoneyFormatter::screenCurrency($amount, 'BDT');

        return [
            'number' => (string) ($state['purchase_number'] ?? ''),
            'date' => self::date($state['purchase_date'] ?? null),
            'supplier' => self::supplierName($state['supplier_id'] ?? null),
            'itemCount' => $lines->count(),
            'pieces' => $pieces,
            'subtotalRaw' => $subtotal,
            'subtotal' => $money($subtotal),
            'costLines' => $costLines,
            'costTotal' => $money($costTotal),
            'discount' => $money($discount),
            'vat' => $money($vat),
            'total' => $money($total),
            'totalRaw' => $total,
            'paid' => $money($paid),
            'due' => $money($due),
            'dueRaw' => $due,
            'landed' => $money($subtotal + $costTotal),
            'paidPercent' => $total > 0 ? (int) min(100, round($paid / $total * 100)) : 0,
            'tradeMissing' => $missing,
            'hasNote' => filled($state['note'] ?? null),
            'note' => (string) ($state['note'] ?? ''),
            'status' => (string) ($state['status'] ?? 'draft'),
        ];
    }

    /**
     * The summary for a view drawn inside the purchase form, wherever the form is hosted: the create / edit pages answer
     * with `formSummary()`; any other host (the "+" quick-add pop-up in the bottom bar) is read from the form's own state.
     *
     * @return array<string, mixed>
     */
    public static function forForm(object $livewire, \Filament\Schemas\Schema $schema): array
    {
        return method_exists($livewire, 'formSummary')
            ? $livewire->formSummary()
            : self::summary($schema->getRawState());
    }

    /**
     * True once the owner has typed something worth a "leave without saving?" question.
     *
     * @param  array<string, mixed>  $state
     */
    public static function hasEntries(array $state): bool
    {
        if (filled($state['supplier_id'] ?? null)) {
            return true;
        }

        if (self::summary($state)['itemCount'] > 0) {
            return true;
        }

        return collect(array_keys(Purchase::CHINA_TO_BD_COST_FIELDS))
            ->contains(fn (string $field): bool => (float) ($state[$field] ?? 0) > 0);
    }

    /**
     * Names (in step order) of the steps that hold the fields a validation error points at.
     *
     * @param  array<int, string>  $errorKeys  e.g. `data.supplier_id`, `data.items.<uuid>.quantity`
     * @return array<int, string>
     */
    public static function stepsWithErrors(array $errorKeys): array
    {
        $trade = ['transport_mode', 'delivery_terms', 'country_of_origin', 'port_of_loading', 'port_of_discharge', 'payment_method_summary',
            'freight_usd', 'exchange_rate', 'terms_conditions', 'pl_certification_note',
            'lc_number', 'lc_date', 'pi_number', 'pi_date', 'ci_number', 'ci_date', 'pl_number', 'pl_date'];

        $steps = [
            'Supplier' => ['supplier_id', 'purchase_date', 'purchase_number'],
            'Items' => ['items', 'product_search'],
            'Costs' => [...array_keys(Purchase::CHINA_TO_BD_COST_FIELDS), 'custom_costs', 'product_costs'],
            'Trade documents' => $trade,
        ];

        $found = [];

        foreach ($errorKeys as $key) {
            $field = explode('.', preg_replace('/^data\./', '', $key))[0];
            $name = 'Review';

            foreach ($steps as $step => $fields) {
                if (in_array($field, $fields, true)) {
                    $name = $step;
                    break;
                }
            }

            $found[$name] = true;
        }

        return collect(['Supplier', 'Items', 'Costs', 'Trade documents', 'Review'])
            ->filter(fn (string $step): bool => isset($found[$step]))
            ->map(fn (string $step): string => __($step))
            ->values()
            ->all();
    }

    /** Short title of an item card: product name and SKU. */
    public static function itemTitle(mixed $productId): string
    {
        if (blank($productId)) {
            return __('Product');
        }

        $product = Product::query()->find($productId);

        if (! $product) {
            return __('Product');
        }

        return $product->sku ? "{$product->name} · {$product->sku}" : (string) $product->name;
    }

    private static function supplierName(mixed $supplierId): ?string
    {
        if (blank($supplierId)) {
            return null;
        }

        return Supplier::query()->find($supplierId)?->name;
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
