<?php

namespace App\Ims\Warehouse;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StorefrontSetting;
use App\Services\ReportService;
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
            ->keyBy(fn ($row): string => substr((string) $row->day, 0, 10));

        $monthly = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1 > self::DAILY_TREND_MAX_DAYS;
        $points = [];
        $cursor = Carbon::parse($from->toDateString(), LocalTime::zone());
        $last = Carbon::parse($to->toDateString(), LocalTime::zone());

        while ($cursor->lte($last)) {
            $day = $cursor->toDateString();
            $key = $monthly ? $cursor->format('Y-m') : $day;
            $points[$key] ??= ['date' => $key, 'sales' => 0.0, 'orders' => 0];

            if ($daily->has($day)) {
                $points[$key]['sales'] = round($points[$key]['sales'] + (float) $daily[$day]->sales, 2);
                $points[$key]['orders'] += (int) $daily[$day]->orders;
            }

            $cursor->addDay();
        }

        return ['unit' => $monthly ? 'month' : 'day', 'points' => array_values($points)];
    }

    /**
     * The products sold most (by pieces, as the web's Top selling products), with what they brought in.
     *
     * @return list<array{product_id: ?int, name: string, image: ?string, quantity: int, revenue: float}>
     */
    public function products(CarbonInterface $from, CarbonInterface $to, int $limit = self::PRODUCT_LIMIT): array
    {
        return OrderItem::query()
            ->selectRaw('product_id, coalesce(sum(quantity), 0) as qty_sold, coalesce(sum(subtotal), 0) as revenue')
            ->whereHas('order', fn (Builder $order) => $order
                ->whereIn('status', Order::ACCOUNTED_STATUSES)
                ->whereDate('order_date', '>=', $from->toDateString())
                ->whereDate('order_date', '<=', $to->toDateString()))
            ->with('product:id,name,image')
            ->groupBy('product_id')
            ->orderByDesc('qty_sold')
            ->orderByDesc('revenue')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (OrderItem $row): array => [
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'name' => (string) ($row->product?->name ?? __('Product')),
                'image' => filled($row->product?->image) ? (string) $row->product->image : null,
                'quantity' => (int) ($row->qty_sold ?? 0),
                'revenue' => round((float) ($row->revenue ?? 0), 2),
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
