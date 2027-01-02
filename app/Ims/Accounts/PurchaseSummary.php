<?php

namespace App\Ims\Accounts;

use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Support\CompanyMedia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * "ক্রয় সামারি" — one month's buying, the way the owner's hand-made report showed it (owner 2027-01-02:
 * the CEO liked a one-page purchase summary with one big figure, a few picture cards and a small table).
 *
 * Every figure is one the ERP already keeps; nothing new is worked out:
 * - which purchases: every purchase of the company whose purchase date falls in the month, except the
 *   cancelled ones and drafts (a draft is not bought yet; the web calls it an incomplete purchase);
 * - goods price = each purchase item's subtotal; import cost = the item's allocated_cost, the purchase's
 *   China-to-BD costs shared out by subtotal (PurchaseWorkflowService::syncLandedCosts()); together they are
 *   the ERP's landed cost, as the Supplier report counts it. Purchase discount and VAT are not in it, and
 *   neither are the costs paid after arrival (packaging, ads), which are not buying or bringing the goods;
 * - the import cost's parts (C&F, duty, freight …) are the purchase's own cost fields shared out the same
 *   way, the last paisa set so the parts add up to the stored allocated cost;
 * - things are grouped by their product category; past five groups, the smallest are put together.
 */
class PurchaseSummary
{
    public const MAX_GROUPS = 5;

    public const MONTHS = 12;

    public function __construct(protected Company $company) {}

    /** The months (Y-m, newest first) that have a counted purchase, at most MONTHS, always with the current month. */
    public function months(CarbonImmutable $now): array
    {
        $dates = $this->counted()
            ->whereNotNull('purchase_date')
            ->where('purchase_date', '>=', $now->startOfMonth()->subMonths(self::MONTHS * 2)->toDateString())
            ->pluck('purchase_date');

        return collect([$now->format('Y-m')])
            ->merge($dates->map(fn ($date): string => CarbonImmutable::parse($date)->format('Y-m')))
            ->unique()
            ->sortDesc()
            ->take(self::MONTHS)
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $purchases = $this->counted()
            ->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])
            ->with(['items.product.category'])
            ->orderBy('purchase_date')
            ->orderBy('id')
            ->get();

        /** @var array<string, array<string, mixed>> $groups */
        $groups = [];

        foreach ($purchases as $purchase) {
            $subtotal = (float) $purchase->items->sum(fn (PurchaseItem $item): float => (float) $item->subtotal);
            $parts = $this->costParts($purchase);

            foreach ($purchase->items as $item) {
                $product = $item->product;
                $key = $product?->category_id ? 'c'.$product->category_id : 'none';
                $groups[$key] ??= [
                    'key' => $key,
                    'name' => $product?->category?->name ?: __('Other things'),
                    'goods' => 0.0,
                    'extra' => 0.0,
                    'pieces' => 0,
                    'products' => [],
                    'costs' => [],
                ];
                $g = &$groups[$key];
                $g['goods'] += (float) $item->subtotal;
                $g['extra'] += (float) $item->allocated_cost;
                $g['pieces'] += (int) $item->quantity;

                $productKey = $product ? 'p'.$product->getKey() : 'i'.$item->getKey();
                $g['products'][$productKey] ??= [
                    'name' => $product?->name ?? __('Deleted product'),
                    'unit' => $product?->unit ?: 'pcs',
                    'quantity' => 0,
                    'amount' => 0.0,
                    'image_url' => $product ? $this->picture($product) : null,
                ];
                $g['products'][$productKey]['quantity'] += (int) $item->quantity;
                $g['products'][$productKey]['amount'] += (float) $item->subtotal;

                if ($subtotal > 0) {
                    $share = (float) $item->subtotal / $subtotal;
                    foreach ($parts as $label => $amount) {
                        $g['costs'][$label] = ($g['costs'][$label] ?? 0.0) + $amount * $share;
                    }
                }
                unset($g);
            }
        }

        $list = collect($groups)
            ->map(fn (array $g): array => [...$g, 'total' => $g['goods'] + $g['extra']])
            ->sortByDesc('total')
            ->values();

        if ($list->count() > self::MAX_GROUPS) {
            $list = $list->take(self::MAX_GROUPS - 1)->push($this->merge($list->slice(self::MAX_GROUPS - 1)));
        }

        $goods = (float) $list->sum('goods');
        $extra = (float) $list->sum('extra');

        return [
            'total' => $this->money($goods + $extra),
            'goods' => $this->money($goods),
            'extra' => $this->money($extra),
            'purchase_count' => $purchases->count(),
            // Bought but not in the godown yet (every status before "received").
            'on_the_way' => $purchases->where('status', '!=', Purchase::STATUS_RECEIVED)->count(),
            'purchases' => $purchases->map(fn (Purchase $p): string => (string) $p->purchase_number)->values()->all(),
            'groups' => $list->map(fn (array $g): array => $this->group($g))->values()->all(),
        ];
    }

    /**
     * The month's figure alone, for the card on the CEO home (owner 2027-01-02): the same purchases and the same
     * money as build(), read with two small queries instead of every item and picture.
     *
     * @return array{total: float, purchase_count: int, on_the_way: int}
     */
    public function monthTotal(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $purchases = $this->counted()
            ->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])
            ->get(['id', 'status']);

        $total = $purchases->isEmpty() ? 0.0 : (float) PurchaseItem::query()
            ->whereIn('purchase_id', $purchases->modelKeys())
            ->selectRaw('COALESCE(SUM(subtotal), 0) + COALESCE(SUM(allocated_cost), 0) AS money')
            ->value('money');

        return [
            'total' => $total,
            'purchase_count' => $purchases->count(),
            'on_the_way' => $purchases->where('status', '!=', Purchase::STATUS_RECEIVED)->count(),
        ];
    }

    /** Purchases that count: not cancelled, not a draft. */
    protected function counted()
    {
        return Purchase::query()->whereNotIn('status', [Purchase::STATUS_CANCELLED, Purchase::STATUS_DRAFT]);
    }

    /**
     * The purchase's China-to-BD costs by name (the fields of Purchase::CHINA_TO_BD_COST_FIELDS and its own
     * custom lines), the same money Purchase::chinaToBdCostTotal() adds up.
     *
     * @return array<string, float>
     */
    protected function costParts(Purchase $purchase): array
    {
        $parts = [];

        foreach (Purchase::CHINA_TO_BD_COST_FIELDS as $field => $label) {
            $amount = (float) ($purchase->{$field} ?? 0);
            if ($amount != 0.0) {
                $parts[__($label)] = ($parts[__($label)] ?? 0.0) + $amount;
            }
        }

        foreach ($purchase->custom_costs ?? [] as $cost) {
            $amount = (float) ($cost['amount'] ?? 0);
            $label = trim((string) ($cost['label'] ?? '')) ?: __('Other cost');
            if ($amount != 0.0) {
                $parts[$label] = ($parts[$label] ?? 0.0) + $amount;
            }
        }

        return $parts;
    }

    /** @param  Collection<int, array<string, mixed>>  $rest */
    protected function merge(Collection $rest): array
    {
        $merged = ['key' => 'rest', 'name' => __('Other things'), 'goods' => 0.0, 'extra' => 0.0, 'pieces' => 0, 'products' => [], 'costs' => [], 'total' => 0.0];

        foreach ($rest as $g) {
            foreach (['goods', 'extra', 'pieces', 'total'] as $field) {
                $merged[$field] += $g[$field];
            }
            foreach ($g['products'] as $key => $p) {
                $merged['products'][$key] = $p;
            }
            foreach ($g['costs'] as $label => $amount) {
                $merged['costs'][$label] = ($merged['costs'][$label] ?? 0.0) + $amount;
            }
        }

        return $merged;
    }

    /** @param  array<string, mixed>  $g */
    protected function group(array $g): array
    {
        $products = collect($g['products'])->sortByDesc('amount')->values();
        $extra = round((float) $g['extra'], 2);

        // The parts, rounded, with the last paisa put on the biggest so they add up to the stored allocated cost.
        $costs = collect($g['costs'])->map(fn (float $a): float => round($a, 2))->filter(fn (float $a): bool => $a != 0.0)->sortDesc();
        if ($extra != 0.0) {
            if ($costs->isEmpty()) {
                $costs = collect([__('Import cost') => $extra]);
            } else {
                $first = $costs->keys()->first();
                $costs[$first] = round($costs[$first] + $extra - $costs->sum(), 2);
            }
        } else {
            $costs = collect();
        }

        return [
            'key' => (string) $g['key'],
            'name' => (string) $g['name'],
            'kinds' => $products->count(),
            'pieces' => (int) $g['pieces'],
            'goods' => $this->money($g['goods']),
            'extra' => $this->money($extra),
            'total' => $this->money($g['goods'] + $extra),
            'image_url' => $products->first(fn (array $p): bool => $p['image_url'] !== null)['image_url'] ?? null,
            'items' => $products->map(fn (array $p): array => [
                'name' => (string) $p['name'],
                'unit' => (string) $p['unit'],
                'quantity' => (int) $p['quantity'],
                'amount' => $this->money($p['amount']),
                'image_url' => $p['image_url'],
            ])->all(),
            'costs' => $costs->map(fn (float $amount, string $label): array => ['label' => $label, 'amount' => $this->money($amount)])->values()->all(),
        ];
    }

    protected function picture(Product $product): ?string
    {
        if (blank($product->image)) {
            return null;
        }

        try {
            return CompanyMedia::filamentPublicUrl((string) $product->image, $this->company) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
