<?php

namespace App\Reports\Figures;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Reports\ReportBreakdown;
use App\Reports\ReportColumn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Why "units sold" and "current stock" of a product do not add up to what was bought. Units sold come from the
 * orders, stock comes from the stock history; an order can be in the first and not in the second (orders copied in
 * from Nuport do not touch stock by themselves), and one sale can be entered twice (from Nuport and from the shop).
 *
 * Always of all time: stock on hand has no period.
 */
final class ProductStockCheck
{
    /** Two orders this many days apart can be one sale that came in from two places. */
    private const DUPLICATE_DAYS = 3;

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $orders = null;

    public function __construct(private readonly Product $product) {}

    /** @return array<int, ReportBreakdown> only the tables that have something to say */
    public function breakdowns(): array
    {
        return array_values(array_filter(
            [$this->history(), $this->bySource(), $this->notTakenOut(), $this->possibleDuplicates()],
            fn (ReportBreakdown $table): bool => ! $table->isEmpty(),
        ));
    }

    /** What went in and out of stock; the lines add up to the current stock. */
    public function history(): ReportBreakdown
    {
        $signed = "CASE WHEN type IN ('sale', 'damage') THEN -ABS(quantity) WHEN type IN ('adjustment', 'transfer') THEN quantity ELSE ABS(quantity) END";
        $own = (int) $this->product->getKey();
        // Linked products of other companies share one stock, so their movements are part of this figure.
        $members = $this->product->stock_pool_id
            ? Product::query()->withoutGlobalScopes()->where('stock_pool_id', $this->product->stock_pool_id)->pluck('id')->all()
            : [$own];

        $sums = StockMovement::query()
            ->withoutGlobalScopes()
            ->whereIn('product_id', $members)
            ->toBase()
            ->groupBy('type')
            ->selectRaw("type, sum(case when product_id = ? then {$signed} else 0 end) as own, sum({$signed}) as everyone", [$own])
            ->get()
            ->keyBy('type');

        $of = fn (string $type): int => (int) ($sums[$type]->everyone ?? 0);
        $ownSales = (int) ($sums['sale']->own ?? 0);

        $rows = [
            ['name' => __('Opening stock'), 'units' => $of('opening')],
            ['name' => __('Purchased'), 'units' => $of('purchase')],
            ['name' => __('Customer returns put back in stock'), 'units' => $of('return')],
            ['name' => __('Stock adjustments'), 'units' => $of('adjustment')],
            ['name' => __('Moved between stocks'), 'units' => $of('transfer')],
            ['name' => __('Damaged'), 'units' => $of('damage')],
            ['name' => __('Taken out by sales'), 'units' => $ownSales],
            ['name' => __('Taken out by sales of linked companies'), 'units' => $of('sale') - $ownSales],
        ];

        // A product with colours counts its stock per colour, which can differ from the history.
        $rows[] = [
            'name' => __('Not explained by the stock history'),
            'units' => (int) $this->product->stock - (int) array_sum(array_column($rows, 'units')),
        ];

        return ReportBreakdown::make('stock_history', __('How the current stock came about'))
            ->columns([
                ReportColumn::text('name', __('Stock history')),
                ReportColumn::number('units', __('Units'))->sum(),
            ])
            ->rows(array_filter($rows, fn (array $row): bool => $row['units'] !== 0))
            ->hint(__('Everything that went in (+) or out (−) of stock, of all time. The total is the current stock.'));
    }

    /** Units sold next to what those orders took out of stock, by where the orders came from. */
    public function bySource(): ReportBreakdown
    {
        $rows = $this->orders()
            ->groupBy('source')
            ->map(fn (Collection $set, string $source): array => [
                'name' => $this->sourceLabel($source),
                'orders' => $set->count(),
                'units' => $set->sum('units'),
                'returned' => $set->sum('returned'),
                'taken' => $set->sum('taken'),
                'missing' => $set->sum('missing'),
            ])
            ->sortByDesc('units')
            ->values();

        return ReportBreakdown::make('stock_sources', __('Units sold and stock taken out'))
            ->columns([
                ReportColumn::text('name', __('Channel')),
                ReportColumn::number('orders', __('Orders'))->sum(),
                ReportColumn::number('units', __('Units sold'))->sum(),
                ReportColumn::number('returned', __('Returned units'))->sum(),
                ReportColumn::number('taken', __('Taken out by sales'))->sum(),
                ReportColumn::number('missing', __('Not taken out of stock'))->sum(),
            ])
            ->rows($rows)
            ->hint(__('All time. "Not taken out of stock" are pieces counted as sold while the stock was never lowered for them, so the stock shows too many. For orders imported from Nuport, use "Stock for imported orders" on the Orders page: look at its preview first.'));
    }

    /** The orders behind "Not taken out of stock", most pieces first. */
    public function notTakenOut(): ReportBreakdown
    {
        return ReportBreakdown::make('stock_missing', __('Orders not taken out of stock'))
            ->columns([
                ReportColumn::text('invoice', __('Invoice'))->linkTo($this->orderLink()),
                ReportColumn::date('date', __('Date')),
                ReportColumn::text('customer', __('Customer')),
                ReportColumn::text('source', __('Channel')),
                ReportColumn::number('units', __('Units sold'))->sum(),
                ReportColumn::number('missing', __('Not taken out of stock'))->sum(),
            ])
            ->rows($this->orders()
                ->where('missing', '>', 0)
                ->sortByDesc('missing')
                ->map(fn (array $order): array => ['source' => $this->sourceLabel($order['source'])] + $order)
                ->values())
            ->wide();
    }

    /**
     * Orders that may be one sale entered twice: same customer, same number of pieces, and either from two different
     * places within a few days or on the same day. Only a list to look at; nothing is left out of any figure.
     */
    public function possibleDuplicates(): ReportBreakdown
    {
        $rows = [];

        foreach ($this->orders()->whereNotNull('customer_id')->groupBy(fn (array $order): string => $order['customer_id'].':'.$order['units']) as $set) {
            $set = $set->sortBy([['date', 'asc'], ['order_id', 'asc']])->values();

            foreach ($set as $index => $order) {
                // Looks back only, so of each pair the later order is listed once.
                $twin = $set->take($index)->last(function (array $earlier) use ($order): bool {
                    $days = abs(Carbon::parse($earlier['date'])->diffInDays(Carbon::parse($order['date'])));

                    return $earlier['source'] === $order['source'] ? $days < 1 : $days <= self::DUPLICATE_DAYS;
                });

                if ($twin !== null) {
                    $rows[] = [
                        'source' => $this->sourceLabel($order['source']),
                        'twin' => $twin['invoice'],
                        'twin_id' => $twin['order_id'],
                        'twin_date' => $twin['date'],
                        'twin_source' => $this->sourceLabel($twin['source']),
                    ] + $order;
                }
            }
        }

        return ReportBreakdown::make('stock_duplicates', __('Orders that may be entered twice'))
            ->columns([
                ReportColumn::text('invoice', __('Invoice'))->linkTo($this->orderLink()),
                ReportColumn::date('date', __('Date')),
                ReportColumn::text('source', __('Channel')),
                ReportColumn::text('customer', __('Customer')),
                ReportColumn::number('units', __('Units sold'))->sum(),
                ReportColumn::text('twin', __('Looks like'))->linkTo($this->orderLink('twin_id')),
                ReportColumn::date('twin_date', __('Date of that order')),
                ReportColumn::text('twin_source', __('Channel of that order')),
            ])
            ->rows(collect($rows)->sortByDesc('units')->values())
            ->hint(__('Same customer and same number of pieces, on the same day or from two different channels within 3 days. They can also be two real orders: open both before you cancel one.'))
            ->wide();
    }

    /**
     * Every order that counts as a sale of this product, with what it took out of stock.
     *
     * @return Collection<int, array{order_id: int, invoice: ?string, date: string, source: string, customer_id: ?int, customer: ?string, units: int, returned: int, taken: int, missing: int}>
     */
    private function orders(): Collection
    {
        if ($this->orders !== null) {
            return $this->orders;
        }

        $productId = $this->product->getKey();

        $items = OrderItem::query()
            ->where('product_id', $productId)
            ->toBase()
            ->groupBy('order_id')
            ->selectRaw('order_id, sum(quantity) as units, sum(coalesce(returned_quantity, 0)) as returned')
            ->get()
            ->keyBy('order_id');

        $taken = StockMovement::query()
            ->where('product_id', $productId)
            ->where('type', 'sale')
            ->where('reference_type', Order::class)
            ->toBase()
            ->groupBy('reference_id')
            ->selectRaw('reference_id, sum(abs(quantity)) as units')
            ->pluck('units', 'reference_id');

        return $this->orders = Order::query()
            ->whereIn('id', OrderItem::query()->where('product_id', $productId)->select('order_id'))
            ->whereIn('status', Order::ACCOUNTED_STATUSES)
            ->with(['customer' => fn ($customer) => $customer->withTrashed()])
            ->orderBy('id')
            ->get(['id', 'company_id', 'order_number', 'order_date', 'source', 'customer_id'])
            ->map(function (Order $order) use ($items, $taken): array {
                $units = (int) ($items[$order->getKey()]->units ?? 0);
                $returned = (int) ($items[$order->getKey()]->returned ?? 0);
                $out = (int) ($taken[$order->getKey()] ?? 0);
                // Pieces Nuport lists as returned are never taken out (NuportHistoryStockService).
                $expected = $order->isHistoricalImport() ? max($units - $returned, 0) : $units;

                return [
                    'order_id' => (int) $order->getKey(),
                    'invoice' => $order->order_number,
                    'date' => substr((string) $order->getRawOriginal('order_date'), 0, 10),
                    'source' => (string) $order->source,
                    'customer_id' => $order->customer_id ? (int) $order->customer_id : null,
                    'customer' => $order->customer?->name,
                    'units' => $units,
                    'returned' => $returned,
                    'taken' => $out,
                    'missing' => max($expected - $out, 0),
                ];
            })
            ->toBase();
    }

    private function sourceLabel(string $source): string
    {
        return $source === '' ? '—' : __(Order::SOURCES[$source] ?? $source);
    }

    private function orderLink(string $key = 'order_id'): \Closure
    {
        // A folded "other orders" line has no order of its own.
        return fn (array $row): ?string => isset($row[$key]) ? OrderResource::getUrl('view', ['record' => $row[$key]]) : null;
    }
}
