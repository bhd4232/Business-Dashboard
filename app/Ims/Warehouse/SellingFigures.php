<?php

namespace App\Ims\Warehouse;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Services\CustomerDueAlertService;
use App\Services\ReportService;
use App\Services\ResellerSalesReportService;
use App\Support\LocalTime;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The figures of the app's Warehouse → Selling (owner request 2026-12-24,
 * docs/mobile-app/SELLING-PLAN.md): how much one company sold, where from,
 * day by day, which products, and the orders still in hand.
 *
 * Adds no rule of its own. A sale is what ReportService counts (an order in
 * Order::ACCOUNTED_STATUSES, by its order_date); "where from" is the order's
 * own `source` with the ERP's labels (the web Orders list's Source filter),
 * a website order also by its site; the stage counts are the app Orders
 * list's. Call it inside the company's CompanyContext: one company and one
 * currency at a time, never summed across companies.
 */
class SellingFigures
{
    public const PRODUCT_LIMIT = 30;

    /** A range longer than this is drawn month by month instead of day by day. */
    public const DAILY_TREND_MAX_DAYS = 62;

    /** Longest range the calendar may ask for (the app's Reports use the same). */
    public const MAX_RANGE_DAYS = 366;

    public const PERIODS = ['today', 'week', 'month', 'range'];

    public function __construct(protected ReportService $reports) {}

    /**
     * The days a request asks for: today, the last 7 days, this month, or calendar days
     * (`from` / `to` as Y-m-d, `to` not before `from`, nothing after today, at most a year).
     * Anything else is today.
     *
     * @return array{0: string, 1: Carbon, 2: Carbon} period, first moment, last moment
     */
    public static function range(?string $period, ?string $from = null, ?string $to = null): array
    {
        $now = LocalTime::now();
        $period = in_array($period, self::PERIODS, true) ? $period : 'today';

        if ($period === 'range') {
            $picked = self::calendarRange($from, $to, $now);

            if ($picked !== null) {
                return ['range', ...$picked];
            }

            $period = 'today';
        }

        return match ($period) {
            'week' => ['week', $now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'month' => ['month', $now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            default => ['today', $now->copy()->startOfDay(), $now->copy()->endOfDay()],
        };
    }

    /** @return array{0: Carbon, 1: Carbon}|null */
    protected static function calendarRange(?string $from, ?string $to, Carbon $now): ?array
    {
        try {
            $start = Carbon::createFromFormat('!Y-m-d', (string) $from, LocalTime::zone());
            $end = Carbon::createFromFormat('!Y-m-d', (string) $to, LocalTime::zone());
        } catch (\Throwable) {
            return null;
        }

        if (! $start || ! $end || $end->lt($start) || $start->gt($now->copy()->endOfDay()) || $start->diffInDays($end) > self::MAX_RANGE_DAYS) {
            return null;
        }

        $end = $end->copy()->endOfDay();

        return [$start->copy()->startOfDay(), $end->gt($now) ? $now->copy()->endOfDay() : $end];
    }

    /** The counted sales between two moments (ReportService's rule). */
    public function sales(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $this->reports->salesBetween($from, $to);
    }

    /**
     * Total sold, number of orders, what of it is paid and still due, and the average order.
     *
     * @return array{sales: float, orders: int, paid: float, due: float, average: float}
     */
    public function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        $row = $this->sales($from, $to)
            ->toBase()
            ->selectRaw('count(*) as orders, coalesce(sum(total_amount), 0) as sales, coalesce(sum(paid_amount), 0) as paid, coalesce(sum(due_amount), 0) as due')
            ->first();

        $orders = (int) ($row->orders ?? 0);
        $sales = round((float) ($row->sales ?? 0), 2);

        return [
            'sales' => $sales,
            'orders' => $orders,
            'paid' => round((float) ($row->paid ?? 0), 2),
            'due' => round((float) ($row->due ?? 0), 2),
            'average' => $orders > 0 ? round($sales / $orders, 2) : 0.0,
        ];
    }

    /**
     * Where the sales came from: one line per order source, a website order also per site,
     * biggest first, with its share of the total.
     *
     * @return list<array{key: string, source: string, storefront_setting_id: ?int, label: string, site: ?string, orders: int, sales: float, share_percent: float}>
     */
    public function sources(CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->sales($from, $to)
            ->toBase()
            ->selectRaw('source, storefront_setting_id, count(*) as orders, coalesce(sum(total_amount), 0) as sales')
            ->groupBy('source', 'storefront_setting_id')
            ->get();

        $siteIds = $rows->pluck('storefront_setting_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $sites = $siteIds === []
            ? collect()
            : StorefrontSetting::query()->with('company')->whereKey($siteIds)->get()->keyBy(fn (StorefrontSetting $s): int => (int) $s->getKey());

        $total = (float) $rows->sum(fn ($row): float => (float) $row->sales);
        $lines = [];

        foreach ($rows as $row) {
            // An order saved before the source existed is the office's own (Order::creating's default).
            $source = filled($row->source) ? (string) $row->source : Order::SOURCE_ADMIN;
            $siteId = filled($row->storefront_setting_id) ? (int) $row->storefront_setting_id : null;
            $key = $source.':'.($siteId ?? 0);
            $site = $siteId !== null ? $sites->get($siteId) : null;
            $sales = round((float) $row->sales, 2);

            if (isset($lines[$key])) {
                $lines[$key]['orders'] += (int) $row->orders;
                $lines[$key]['sales'] = round($lines[$key]['sales'] + $sales, 2);

                continue;
            }

            $lines[$key] = [
                'key' => $key,
                'source' => $source,
                'storefront_setting_id' => $siteId,
                'label' => self::sourceLabel($source),
                'site' => $site instanceof StorefrontSetting ? ($site->siteDomain() ?: $site->siteTypeLabel()) : null,
                'orders' => (int) $row->orders,
                'sales' => $sales,
                'share_percent' => 0.0,
            ];
        }

        $lines = array_values($lines);

        foreach ($lines as &$line) {
            $line['share_percent'] = $total > 0 ? round($line['sales'] / $total * 100, 1) : 0.0;
        }
        unset($line);

        usort($lines, fn (array $a, array $b): int => ($b['sales'] <=> $a['sales']) ?: ($b['orders'] <=> $a['orders']) ?: strcmp($a['key'], $b['key']));

        return $lines;
    }

    /** The ERP's own name of an order source, in the reader's language. */
    public static function sourceLabel(string $source): string
    {
        $label = Order::SOURCES[$source] ?? str($source)->replace('_', ' ')->headline()->toString();

        return __($label);
    }

    /**
     * Sales day by day (every day in the range, empty days at nought), or month by month when
     * the range is longer than two months.
     *
     * @return array{unit: string, points: list<array{date: string, sales: float, orders: int}>}
     */
    public function trend(CarbonInterface $from, CarbonInterface $to): array
    {
        $daily = $this->sales($from, $to)
            ->toBase()
            ->selectRaw('date(order_date) as day, count(*) as orders, coalesce(sum(total_amount), 0) as sales')
            ->groupBy('day')
            ->get()
            ->keyBy(fn ($row): string => substr((string) $row->day, 0, 10))
            ->map(fn ($row): array => ['sales' => (float) $row->sales, 'orders' => (int) $row->orders]);

        return $this->fill($from, $to, $daily);
    }

    /**
     * The items of the counted orders in the range, each with its live product (a product in the
     * Trash reads as none, as in ReportService::profitForExport(): no cost price, no name).
     */
    protected function itemsQuery(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', Order::ACCOUNTED_STATUSES)
            ->whereDate('orders.order_date', '>=', $from->toDateString())
            ->whereDate('orders.order_date', '<=', $to->toDateString())
            ->leftJoin('products', fn ($join) => $join->on('products.id', '=', 'order_items.product_id')->whereNull('products.deleted_at'));
    }

    /** What an item cost: its own buying price when saved, else the product's (ReportService::profitForExport()). */
    protected const ITEM_COST = 'order_items.quantity * coalesce(order_items.unit_cost, products.cost_price, 0)';

    /**
     * The profit of the range, exactly as the ERP's Profit report adds it up: products sold less
     * their buying price, plus the delivery and packaging charges the customers paid, less the
     * discounts and the orders' own costs (courier, COD, anything staff entered). VAT stays out.
     *
     * @return array{profit: float, margin_percent: float}
     */
    public function profit(CarbonInterface $from, CarbonInterface $to, ?float $sales = null): array
    {
        $items = $this->itemsQuery($from, $to)
            ->toBase()
            ->selectRaw('coalesce(sum(order_items.subtotal), 0) as revenue, coalesce(sum('.self::ITEM_COST.'), 0) as cost')
            ->first();

        $orders = $this->sales($from, $to)
            ->toBase()
            ->selectRaw('coalesce(sum(shipping_fee), 0) + coalesce(sum(packaging_fee), 0) - coalesce(sum(discount), 0) as extra')
            ->first();

        $costs = (float) OrderCost::query()
            ->whereIn('order_id', $this->sales($from, $to)->select('id'))
            ->sum('amount');

        $profit = round((float) ($items->revenue ?? 0) - (float) ($items->cost ?? 0) + (float) ($orders->extra ?? 0) - $costs, 2);
        $sales ??= $this->totals($from, $to)['sales'];

        return [
            'profit' => $profit,
            'margin_percent' => $sales > 0 ? round($profit / $sales * 100, 1) : 0.0,
        ];
    }

    /**
     * The products sold in the range, most pieces first, each with what it brought in, its buying
     * price and its profit (the item part of the Profit report). With `$search`, only products whose
     * name or SKU matches, and also the matching products that did not sell, at nought, so "did my
     * product sell?" always has an answer.
     *
     * @return list<array{product_id: ?int, name: string, sku: ?string, image: ?string, quantity: int, orders: int, revenue: float, cost: float, profit: float, sold: bool}>
     */
    public function products(CarbonInterface $from, CarbonInterface $to, int $limit = self::PRODUCT_LIMIT, ?string $search = null, string $sort = 'quantity'): array
    {
        $search = trim((string) $search);
        // Most pieces first (default), or most money, or most profit (owner 2026-12-24, plan §8).
        $order = match ($sort) {
            'revenue' => 'revenue',
            'profit' => 'profit',
            default => 'qty_sold',
        };
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search).'%';

        $sold = $this->itemsQuery($from, $to)
            ->toBase()
            ->selectRaw('order_items.product_id as product_id, coalesce(sum(order_items.quantity), 0) as qty_sold, count(distinct order_items.order_id) as orders, coalesce(sum(order_items.subtotal), 0) as revenue, coalesce(sum('.self::ITEM_COST.'), 0) as cost, coalesce(sum(order_items.subtotal), 0) - coalesce(sum('.self::ITEM_COST.'), 0) as profit')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('products.name', 'like', $like)->orWhere('products.sku', 'like', $like)))
            ->groupBy('order_items.product_id')
            ->orderByDesc($order)
            ->orderByDesc('qty_sold')
            ->orderByDesc('revenue')
            ->limit(max(1, $limit))
            ->get();

        $ids = $sold->pluck('product_id')->filter()->map(fn ($id): int => (int) $id)->all();
        $names = $ids === [] ? collect() : Product::query()->withTrashed()->whereKey($ids)->get(['id', 'name', 'sku', 'image'])->keyBy('id');

        $rows = $sold->map(function (object $row) use ($names): array {
            $product = $row->product_id !== null ? $names->get((int) $row->product_id) : null;
            $revenue = round((float) $row->revenue, 2);
            $cost = round((float) $row->cost, 2);

            return [
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'name' => (string) ($product?->name ?? __('Product')),
                'sku' => $product?->sku,
                'image' => filled($product?->image) ? (string) $product->image : null,
                'quantity' => (int) $row->qty_sold,
                'orders' => (int) $row->orders,
                'revenue' => $revenue,
                'cost' => $cost,
                'profit' => round($revenue - $cost, 2),
                'sold' => true,
            ];
        })->values()->all();

        if ($search !== '' && count($rows) < $limit) {
            Product::query()
                ->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                ->whereNotIn('id', $ids)
                ->orderBy('name')
                ->limit($limit - count($rows))
                ->get(['id', 'name', 'sku', 'image'])
                ->each(function (Product $product) use (&$rows): void {
                    $rows[] = [
                        'product_id' => (int) $product->getKey(), 'name' => (string) $product->name, 'sku' => $product->sku,
                        'image' => filled($product->image) ? (string) $product->image : null,
                        'quantity' => 0, 'orders' => 0, 'revenue' => 0.0, 'cost' => 0.0, 'profit' => 0.0, 'sold' => false,
                    ];
                });
        }

        return $rows;
    }

    /**
     * One product's selling in the range: pieces, money, profit, the prices it went for, where
     * from, day by day, and its latest orders; also when it last sold at all and its stock now.
     *
     * @return array<string, mixed>
     */
    public function product(Product $product, CarbonInterface $from, CarbonInterface $to): array
    {
        $mine = fn () => $this->itemsQuery($from, $to)->where('order_items.product_id', $product->getKey());

        $sum = $mine()->toBase()
            ->selectRaw('coalesce(sum(order_items.quantity), 0) as qty, count(distinct order_items.order_id) as orders, coalesce(sum(order_items.subtotal), 0) as revenue, coalesce(sum('.self::ITEM_COST.'), 0) as cost, min(order_items.unit_price) as low, max(order_items.unit_price) as high')
            ->first();

        $qty = (int) ($sum->qty ?? 0);
        $revenue = round((float) ($sum->revenue ?? 0), 2);
        $cost = round((float) ($sum->cost ?? 0), 2);

        // Where it sold: the order's source, a website order by its site.
        $sourceRows = $mine()->toBase()
            ->selectRaw('orders.source as source, orders.storefront_setting_id as site_id, coalesce(sum(order_items.quantity), 0) as qty, coalesce(sum(order_items.subtotal), 0) as revenue')
            ->groupBy('orders.source', 'orders.storefront_setting_id')
            ->get();
        $siteIds = $sourceRows->pluck('site_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $sites = $siteIds === [] ? collect() : StorefrontSetting::query()->whereKey($siteIds)->get()->keyBy(fn (StorefrontSetting $s): int => (int) $s->getKey());
        $sources = [];
        foreach ($sourceRows as $row) {
            $source = filled($row->source) ? (string) $row->source : Order::SOURCE_ADMIN;
            $siteId = filled($row->site_id) ? (int) $row->site_id : null;
            $key = $source.':'.($siteId ?? 0);
            $site = $siteId !== null ? $sites->get($siteId) : null;
            $sources[$key] ??= [
                'key' => $key, 'source' => $source, 'storefront_setting_id' => $siteId, 'label' => self::sourceLabel($source),
                'site' => $site instanceof StorefrontSetting ? ($site->siteDomain() ?: $site->siteTypeLabel()) : null,
                'quantity' => 0, 'revenue' => 0.0, 'share_percent' => 0.0,
            ];
            $sources[$key]['quantity'] += (int) $row->qty;
            $sources[$key]['revenue'] = round($sources[$key]['revenue'] + (float) $row->revenue, 2);
        }
        $sources = array_values($sources);
        foreach ($sources as &$line) {
            $line['share_percent'] = $revenue > 0 ? round($line['revenue'] / $revenue * 100, 1) : 0.0;
        }
        unset($line);
        usort($sources, fn (array $a, array $b): int => ($b['revenue'] <=> $a['revenue']) ?: ($b['quantity'] <=> $a['quantity']));

        $daily = $mine()->toBase()
            ->selectRaw('date(orders.order_date) as day, count(distinct order_items.order_id) as orders, coalesce(sum(order_items.quantity), 0) as qty, coalesce(sum(order_items.subtotal), 0) as revenue')
            ->groupBy('day')
            ->get()
            ->keyBy(fn ($row): string => substr((string) $row->day, 0, 10))
            ->map(fn ($row): array => ['sales' => (float) $row->revenue, 'orders' => (int) $row->orders, 'quantity' => (int) $row->qty]);

        $recent = $mine()
            ->with(['order:id,order_number,order_date,customer_id,customer_name,company_id', 'order.customer:id,name'])
            ->select('order_items.*')
            ->orderByDesc('orders.order_date')
            ->orderByDesc('orders.id')
            ->limit(20)
            ->get()
            ->map(fn (OrderItem $item): array => [
                'order_id' => (int) $item->order_id,
                'order_number' => (string) ($item->order?->order_number ?? ''),
                'order_date' => optional($item->order?->order_date)->toDateString(),
                'customer_name' => (string) ($item->order?->customer?->name ?? $item->order?->customer_name ?? ''),
                'quantity' => (int) $item->quantity,
                'unit_price' => round((float) $item->unit_price, 2),
                'total' => round((float) $item->subtotal, 2),
            ])
            ->values()
            ->all();

        $lastSold = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', Order::ACCOUNTED_STATUSES)
            ->where('order_items.product_id', $product->getKey())
            ->max('orders.order_date');

        return [
            'quantity' => $qty,
            'orders' => (int) ($sum->orders ?? 0),
            'revenue' => $revenue,
            'cost' => $cost,
            'profit' => round($revenue - $cost, 2),
            'average_price' => $qty > 0 ? round($revenue / $qty, 2) : 0.0,
            'lowest_price' => $sum->low !== null ? round((float) $sum->low, 2) : null,
            'highest_price' => $sum->high !== null ? round((float) $sum->high, 2) : null,
            'last_sold' => $lastSold ? substr((string) $lastSold, 0, 10) : null,
            'stock' => (int) ($product->stock ?? 0),
            'reorder_level' => (int) ($product->reorder_level ?? 0),
            // At or below its low-stock level: the ERP's Low Stock report rule (LowStockAlertService).
            'low_stock' => (int) ($product->stock ?? 0) <= (int) ($product->reorder_level ?? 0),
            'sources' => $sources,
            'trend' => $this->fill($from, $to, $daily),
            'recent' => $recent,
        ];
    }

    /**
     * Every day of the range (or every month of a long one), empty days at nought.
     *
     * @param  \Illuminate\Support\Collection<string, array{sales: float, orders: int, quantity?: int}>  $daily  keyed by Y-m-d
     * @return array{unit: string, points: list<array{date: string, sales: float, orders: int, quantity: int}>}
     */
    protected function fill(CarbonInterface $from, CarbonInterface $to, \Illuminate\Support\Collection $daily): array
    {
        $monthly = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1 > self::DAILY_TREND_MAX_DAYS;
        $points = [];
        $cursor = Carbon::parse($from->toDateString(), LocalTime::zone());
        $last = Carbon::parse($to->toDateString(), LocalTime::zone());

        while ($cursor->lte($last)) {
            $day = $cursor->toDateString();
            $key = $monthly ? $cursor->format('Y-m') : $day;
            $points[$key] ??= ['date' => $key, 'sales' => 0.0, 'orders' => 0, 'quantity' => 0];

            if ($daily->has($day)) {
                $points[$key]['sales'] = round($points[$key]['sales'] + (float) $daily[$day]['sales'], 2);
                $points[$key]['orders'] += (int) $daily[$day]['orders'];
                $points[$key]['quantity'] += (int) ($daily[$day]['quantity'] ?? 0);
            }

            $cursor->addDay();
        }

        return ['unit' => $monthly ? 'month' : 'day', 'points' => array_values($points)];
    }

    /** Money customers paid in the range (ReportService's rule). */
    /**
     * One product's pieces and money in other days, against these days (owner 2026-12-24, plan §8).
     *
     * @return array{from: string, to: string, quantity: int, revenue: float, change_percent: float|null}
     */
    public function productPrevious(Product $product, string $period, CarbonInterface $from, CarbonInterface $to, int $quantity): array
    {
        [$pFrom, $pTo] = self::previousRange($period, $from, $to);
        $row = $this->itemsQuery($pFrom, $pTo)
            ->where('order_items.product_id', $product->getKey())
            ->toBase()
            ->selectRaw('coalesce(sum(order_items.quantity), 0) as qty, coalesce(sum(order_items.subtotal), 0) as revenue')
            ->first();
        $before = (int) ($row->qty ?? 0);

        return [
            'from' => $pFrom->toDateString(),
            'to' => $pTo->toDateString(),
            'quantity' => $before,
            'revenue' => round((float) ($row->revenue ?? 0), 2),
            'change_percent' => $before > 0 ? round(($quantity - $before) / $before * 100, 1) : null,
        ];
    }

    /**
     * What wants the boss's eye in these days (owner 2026-12-24, plan §8), from the ERP's own rules:
     * products sold for less than they cost (the Profit report's item rule), and products that sold
     * while their stock is at or below its low-stock level (the Low Stock report's rule).
     *
     * @return array{loss: list<array<string, mixed>>, low_stock: list<array<string, mixed>>}
     */
    public function attention(CarbonInterface $from, CarbonInterface $to, int $limit = 5): array
    {
        $loss = $this->itemsQuery($from, $to)
            ->toBase()
            ->selectRaw('order_items.product_id as product_id, coalesce(sum(order_items.quantity), 0) as qty_sold, coalesce(sum(order_items.subtotal), 0) as revenue, coalesce(sum('.self::ITEM_COST.'), 0) as cost')
            ->whereNotNull('order_items.product_id')
            ->groupBy('order_items.product_id')
            ->havingRaw('coalesce(sum(order_items.subtotal), 0) - coalesce(sum('.self::ITEM_COST.'), 0) < -0.005')
            ->orderByRaw('coalesce(sum(order_items.subtotal), 0) - coalesce(sum('.self::ITEM_COST.'), 0)')
            ->limit($limit)
            ->get();

        $low = $this->itemsQuery($from, $to)
            ->toBase()
            ->selectRaw('order_items.product_id as product_id, coalesce(sum(order_items.quantity), 0) as qty_sold, coalesce(sum(order_items.subtotal), 0) as revenue, coalesce(sum('.self::ITEM_COST.'), 0) as cost')
            ->whereNotNull('products.id')
            ->whereColumn('products.stock', '<=', 'products.reorder_level')
            ->groupBy('order_items.product_id')
            ->orderByDesc('qty_sold')
            ->limit($limit)
            ->get();

        $ids = $loss->pluck('product_id')->merge($low->pluck('product_id'))->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $products = $ids === [] ? collect() : Product::query()->withTrashed()->whereKey($ids)->get(['id', 'name', 'sku', 'image', 'stock', 'reorder_level'])->keyBy('id');

        $row = function (object $r) use ($products): array {
            $product = $products->get((int) $r->product_id);
            $revenue = round((float) $r->revenue, 2);
            $cost = round((float) $r->cost, 2);

            return [
                'product_id' => (int) $r->product_id,
                'name' => (string) ($product?->name ?? __('Product')),
                'sku' => $product?->sku,
                'image' => filled($product?->image) ? (string) $product->image : null,
                'quantity' => (int) $r->qty_sold,
                'revenue' => $revenue,
                'profit' => round($revenue - $cost, 2),
                'stock' => (int) ($product?->stock ?? 0),
                'reorder_level' => (int) ($product?->reorder_level ?? 0),
            ];
        };

        return [
            'loss' => $loss->map($row)->values()->all(),
            'low_stock' => $low->map($row)->values()->all(),
        ];
    }

    public function collected(CarbonInterface $from, CarbonInterface $to): float
    {
        return $this->reports->collectedBetween($from, $to);
    }

    /**
     * The same number of days just before the range, to compare with: yesterday for today, the 7
     * days before for 7 days, last month up to the same day for this month, the days before a
     * calendar range.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function previousRange(string $period, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = Carbon::parse($from->toDateString(), LocalTime::zone());
        $to = Carbon::parse($to->toDateString(), LocalTime::zone());

        if ($period === 'month') {
            $start = $from->copy()->subMonthNoOverflow()->startOfMonth();
            $end = $start->copy()->addDays($from->diffInDays($to))->min($start->copy()->endOfMonth());

            return [$start->startOfDay(), $end->endOfDay()];
        }

        $days = (int) $from->diffInDays($to) + 1;

        return [$from->copy()->subDays($days)->startOfDay(), $from->copy()->subDay()->endOfDay()];
    }

    /**
     * Sales of the days just before, and how much this range is up or down on them (null when
     * nothing was sold before).
     *
     * @return array{from: string, to: string, sales: float, change_percent: ?float}
     */
    public function previous(string $period, CarbonInterface $from, CarbonInterface $to, float $sales): array
    {
        [$pFrom, $pTo] = self::previousRange($period, $from, $to);
        $before = $this->totals($pFrom, $pTo)['sales'];

        return [
            'from' => $pFrom->toDateString(),
            'to' => $pTo->toDateString(),
            'sales' => $before,
            'change_percent' => $before > 0 ? round(($sales - $before) / $before * 100, 1) : null,
        ];
    }

    /**
     * Orders of the range that did not become sales: cancelled, and returned (refunded too, as on
     * the ERP's Reseller sales report).
     *
     * @return array{cancelled: array{orders: int, amount: float}, returned: array{orders: int, amount: float}}
     */
    public function lost(CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = Order::query()
            ->whereIn('status', [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED])
            ->whereDate('order_date', '>=', $from->toDateString())
            ->whereDate('order_date', '<=', $to->toDateString())
            ->toBase()
            ->selectRaw('status, count(*) as orders, coalesce(sum(total_amount), 0) as amount')
            ->groupBy('status')
            ->get();

        $out = ['cancelled' => ['orders' => 0, 'amount' => 0.0], 'returned' => ['orders' => 0, 'amount' => 0.0]];
        foreach ($rows as $row) {
            $key = $row->status === Order::STATUS_CANCELLED ? 'cancelled' : 'returned';
            $out[$key]['orders'] += (int) $row->orders;
            $out[$key]['amount'] = round($out[$key]['amount'] + (float) $row->amount, 2);
        }

        return $out;
    }

    /**
     * The customers who bought most in the range (counted orders), with what they still owe.
     *
     * @return list<array{customer_id: int, name: string, phone: ?string, orders: int, sales: float, due: float}>
     */
    public function customers(CarbonInterface $from, CarbonInterface $to, int $limit = 5): array
    {
        $rows = $this->sales($from, $to)
            ->whereNotNull('customer_id')
            ->toBase()
            ->selectRaw('customer_id, count(*) as orders, coalesce(sum(total_amount), 0) as sales')
            ->groupBy('customer_id')
            ->orderByDesc('sales')
            ->limit(max(1, $limit))
            ->get();

        $people = Customer::query()->whereKey($rows->pluck('customer_id')->all())->get(['id', 'name', 'phone', 'current_balance'])->keyBy('id');

        return $rows->map(function (object $row) use ($people): array {
            $person = $people->get((int) $row->customer_id);

            return [
                'customer_id' => (int) $row->customer_id,
                'name' => (string) ($person?->name ?? ''),
                'phone' => $person?->phone,
                'orders' => (int) $row->orders,
                'sales' => round((float) $row->sales, 2),
                'due' => round(max(0.0, (float) ($person?->current_balance ?? 0)), 2),
            ];
        })->values()->all();
    }

    /**
     * What customers owe now (the ERP's Customer dues report), biggest first.
     *
     * @return array{total: float, count: int, customers: list<array{customer_id: int, name: string, phone: ?string, due: float}>}
     */
    public function dues(int $limit = 100): array
    {
        $dues = app(CustomerDueAlertService::class);

        return [
            'total' => round($dues->totalDue(), 2),
            'count' => $dues->count(),
            'customers' => $dues->query()
                ->orderByDesc('current_balance')
                ->orderBy('name')
                ->limit(max(1, $limit))
                ->get(['id', 'name', 'phone', 'current_balance'])
                ->map(fn (Customer $c): array => [
                    'customer_id' => (int) $c->getKey(),
                    'name' => (string) $c->name,
                    'phone' => $c->phone,
                    'due' => round((float) $c->current_balance, 2),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Each reseller's selling in the range (the ERP's Reseller sales report), biggest first;
     * resellers with nothing in the range are left out.
     *
     * @return list<array{id: int, name: string, orders: int, cancelled: int, returned: int, sales: float, profit: float, payable: float}>
     */
    public function resellers(CarbonInterface $from, CarbonInterface $to): array
    {
        return app(ResellerSalesReportService::class)->rows($from, $to)
            ->filter(fn (array $r): bool => $r['orders'] > 0 || $r['cancelled'] > 0 || $r['returned'] > 0)
            ->sortByDesc('sales')
            ->map(fn (array $r): array => [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'orders' => (int) $r['orders'],
                'cancelled' => (int) $r['cancelled'],
                'returned' => (int) $r['returned'],
                'sales' => round((float) $r['sales'], 2),
                'profit' => round((float) $r['profit'], 2),
                'payable' => round((float) $r['payable'], 2),
            ])
            ->values()
            ->all();
    }

    /**
     * Orders in hand right now, counted as the app's Orders list counts them; "waiting" is an
     * order still in Draft (not confirmed yet, e.g. a new website order).
     *
     * @return array{waiting: int, confirmed: int, processing: int, shipping: int}
     */
    public function stages(): array
    {
        return [
            'waiting' => Order::query()->where('status', Order::STATUS_DRAFT)->count(),
            'confirmed' => Order::query()->where('status', Order::STATUS_CONFIRMED)->count(),
            'processing' => Order::query()
                ->where('status', Order::STATUS_PROCESSING)
                ->whereNotIn('delivery_status', Order::SHIPPING_DELIVERY_STATUSES)
                ->count(),
            'shipping' => Order::query()
                ->where('status', Order::STATUS_PROCESSING)
                ->whereIn('delivery_status', Order::SHIPPING_DELIVERY_STATUSES)
                ->count(),
        ];
    }

    /**
     * The three numbers on the Selling door: sold today, orders today, waiting to be confirmed.
     *
     * @return array{sales_today: float, orders_today: int, waiting: int}
     */
    public function door(): array
    {
        [, $from, $to] = self::range('today');
        $today = $this->totals($from, $to);

        return [
            'sales_today' => $today['sales'],
            'orders_today' => $today['orders'],
            'waiting' => Order::query()->where('status', Order::STATUS_DRAFT)->count(),
        ];
    }
}
