<?php

namespace App\Reports\Figures;

use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ResellerCommission;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerTeamCommission;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\DivisionResolver;
use App\Support\ResellerPayoutExpenses;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Every sales number of one period, worked out once from the orders, their lines, costs and commissions and
 * the period's expenses, so the Sales report, the Business summary and their files can never disagree.
 *
 * The money rules (the Product Profit report's, plus the costs that report does not take):
 * - sales = what the orders that count were billed (confirmed, processing, completed);
 * - revenue = product lines + delivery + packaging − discount (VAT is not income);
 * - cost of the sales = product cost at the time of sale + the order's own costs (courier, COD, extra
 *   parcels, samples) + the reseller's commission (and their team leader's share);
 * - loss on returned / cancelled orders = their costs, less a return charge taken back from a reseller,
 *   plus goods a customer sent back damaged;
 * - other expenses = Expenses of the period, without those paid for a supplier (they are settled in the
 *   supplier's account) and without a reseller's withdrawal (their profit is already in the cost of the sales);
 * - net profit = revenue − cost of the sales − other expenses − loss.
 *
 * Orders are picked by their order date.
 */
final class SalesFigures
{
    public const DELIVERED = 'delivered';

    public const SHIPPING = 'shipping';

    public const PROCESSING = 'processing';

    public const AWAITING = 'awaiting';

    public const RETURNED = 'returned';

    public const CANCELLED = 'cancelled';

    public const UNKNOWN_REGION = 'unknown';

    /** @var array<int, array<string, mixed>>|null order id => order with its money */
    private ?array $orders = null;

    /** @var array<string, mixed>|null */
    private ?array $totals = null;

    /** @var array<int, array{name: ?string, phone: ?string, address: ?string}> */
    private array $customers = [];

    /** @var Collection<int, object>|null */
    private ?Collection $expenses = null;

    /** @var array<int, float>|null */
    private ?array $recovered = null;

    /** @var array<int, float>|null */
    private ?array $damaged = null;

    /**
     * @param  int|null  $productId  only the orders with a line of this product. For the product reports, which
     *                               read orders() alone: totals() still counts every expense of the period.
     */
    public function __construct(
        public readonly CarbonInterface $from,
        public readonly CarbonInterface $to,
        private readonly ?int $productId = null,
    ) {}

    /** @return array<string, string> bucket => label, in the order they are shown */
    public static function bucketLabels(): array
    {
        return [
            self::DELIVERED => __('Delivered'),
            self::SHIPPING => __('With the courier'),
            self::PROCESSING => __('Being prepared'),
            self::AWAITING => __('Waiting for confirmation'),
            self::RETURNED => __('Returned'),
            self::CANCELLED => __('Cancelled'),
        ];
    }

    /** Where an order stands for this report: exactly one of the bucket constants. */
    public static function bucketOf(string $status, ?string $deliveryStatus): string
    {
        return match (true) {
            $status === Order::STATUS_CANCELLED => self::CANCELLED,
            in_array($status, [Order::STATUS_RETURNED, Order::STATUS_REFUNDED], true),
            $deliveryStatus === CourierBooking::STATUS_RETURNED => self::RETURNED,
            $status === Order::STATUS_COMPLETED,
            $deliveryStatus === CourierBooking::STATUS_DELIVERED => self::DELIVERED,
            in_array($deliveryStatus, Order::SHIPPING_DELIVERY_STATUSES, true) => self::SHIPPING,
            $status === Order::STATUS_DRAFT => self::AWAITING,
            default => self::PROCESSING,
        };
    }

    /** True when an order is still open: neither delivered nor returned nor cancelled. */
    public static function isPending(string $bucket): bool
    {
        return in_array($bucket, [self::SHIPPING, self::PROCESSING, self::AWAITING], true);
    }

    /**
     * Every order of the period, any status, oldest id first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function orders(): array
    {
        if ($this->orders !== null) {
            return $this->orders;
        }

        $query = $this->orderQuery();
        $ids = (clone $query)->select('orders.id');

        $rows = (clone $query)
            ->orderBy('orders.id')
            ->toBase()
            ->get([
                'orders.id', 'orders.order_number', 'orders.order_date', 'orders.status', 'orders.delivery_status',
                'orders.delivery_method', 'orders.source', 'orders.shipping_zone', 'orders.customer_id',
                'orders.reseller_customer_id', 'orders.subtotal', 'orders.discount', 'orders.vat', 'orders.shipping_fee',
                'orders.packaging_fee', 'orders.total_amount', 'orders.paid_amount', 'orders.due_amount', 'orders.note', 'orders.delivery_address',
            ]);

        $lines = OrderItem::query()
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('order_items.order_id', $ids)
            ->toBase()
            ->groupBy('order_items.order_id')
            ->selectRaw('order_items.order_id as order_id, sum(order_items.quantity) as quantity, sum(coalesce(order_items.returned_quantity, 0)) as returned_quantity, sum(order_items.subtotal) as subtotal, sum(order_items.quantity * coalesce(order_items.unit_cost, products.cost_price, 0)) as cogs')
            ->get()
            ->keyBy('order_id');

        $costs = OrderCost::query()
            ->whereIn('order_id', $ids)
            ->toBase()
            ->groupBy('order_id', 'cost_head')
            ->selectRaw('order_id, cost_head, sum(amount) as amount')
            ->get()
            ->groupBy('order_id');

        $commissions = ResellerCommission::query()
            ->whereIn('order_id', $ids)
            ->where('status', '!=', ResellerCommission::STATUS_CANCELLED)
            ->toBase()
            ->groupBy('order_id')
            ->selectRaw('order_id, sum(amount) as amount')
            ->pluck('amount', 'order_id');

        // The team leader's part of an order is paid by the company too (a part staff decided not to pay is not).
        $teamShares = ResellerTeamCommission::query()
            ->whereIn('order_id', $ids)
            ->where('status', '!=', ResellerCommission::STATUS_CANCELLED)
            ->toBase()
            ->groupBy('order_id')
            ->selectRaw('order_id, sum(amount - forfeited_amount) as amount')
            ->pluck('amount', 'order_id');

        $this->customers = Customer::query()
            ->withTrashed()
            ->where(fn (Builder $customers): Builder => $customers
                ->whereIn('customers.id', (clone $query)->select('orders.customer_id'))
                ->orWhereIn('customers.id', (clone $query)->select('orders.reseller_customer_id')))
            ->toBase()
            ->get(['id', 'name', 'phone', 'address'])
            ->keyBy('id')
            ->map(fn (object $customer): array => ['name' => $customer->name, 'phone' => $customer->phone, 'address' => $customer->address])
            ->all();

        // The newest booking of each order: its address is where the parcel really went.
        $bookings = CourierBooking::query()
            ->whereIn('order_id', $ids)
            ->orderBy('id')
            ->toBase()
            ->get(['id', 'order_id', 'courier_provider_id', 'recipient_address'])
            ->keyBy('order_id');

        $resolver = new DivisionResolver;
        $orders = [];

        foreach ($rows as $row) {
            $line = $lines->get($row->id);
            $orderCosts = $costs->get($row->id, collect())->pluck('amount', 'cost_head');
            $booking = $bookings->get($row->id);
            $status = (string) $row->status;

            $courier = (float) ($orderCosts[OrderCost::HEAD_COURIER_DELIVERY] ?? 0) + (float) ($orderCosts[OrderCost::HEAD_EXTRA_SHIPMENT] ?? 0);
            $cod = (float) ($orderCosts[OrderCost::HEAD_COD] ?? 0);
            $allCosts = (float) $orderCosts->sum();

            $revenue = (float) ($line->subtotal ?? 0) + (float) $row->shipping_fee + (float) $row->packaging_fee - (float) $row->discount;
            $cogs = (float) ($line->cogs ?? 0);
            $commission = (float) ($commissions[$row->id] ?? 0) + (float) ($teamShares[$row->id] ?? 0);
            $accounted = in_array($status, Order::ACCOUNTED_STATUSES, true);
            $region = $this->region($resolver, $booking?->recipient_address, $row);

            $orders[(int) $row->id] = [
                'id' => (int) $row->id,
                'number' => $row->order_number,
                'date' => substr((string) $row->order_date, 0, 10),
                'status' => $status,
                'delivery_status' => $row->delivery_status,
                'delivery_method' => $row->delivery_method ?: Order::DELIVERY_COURIER,
                'source' => (string) $row->source,
                'customer_id' => $row->customer_id ? (int) $row->customer_id : null,
                'customer' => $this->customers[$row->customer_id]['name'] ?? null,
                'phone' => $this->customers[$row->customer_id]['phone'] ?? null,
                'reseller' => $row->reseller_customer_id ? ($this->customers[$row->reseller_customer_id]['name'] ?? null) : null,
                'courier_provider_id' => $booking?->courier_provider_id,
                'division' => $region['division'],
                'district' => $region['district'],
                'bucket' => self::bucketOf($status, $row->delivery_status),
                'accounted' => $accounted,
                'total' => (float) $row->total_amount,
                'vat' => (float) $row->vat,
                'delivery_charge' => (float) $row->shipping_fee,
                'revenue' => round($revenue, 2),
                'cogs' => round($cogs, 2),
                'courier_cost' => round($courier, 2),
                'cod_charge' => round($cod, 2),
                'other_cost' => round($allCosts - $courier - $cod, 2),
                'order_cost' => round($allCosts, 2),
                'commission' => round($commission, 2),
                'cost' => round($cogs + $allCosts + $commission, 2),
                'profit' => round($revenue - $cogs - $allCosts - $commission, 2),
                'quantity' => (int) ($line->quantity ?? 0),
                'returned_quantity' => (int) ($line->returned_quantity ?? 0),
                'paid' => (float) $row->paid_amount,
                'due' => (float) $row->due_amount,
            ];
        }

        return $this->orders = $orders;
    }

    /** The orders that count as sales. @return Collection<int, array<string, mixed>> */
    public function sales(): Collection
    {
        return collect($this->orders())->where('accounted', true)->values();
    }

    /** @return array<string, mixed> every headline number of the period */
    public function totals(): array
    {
        if ($this->totals !== null) {
            return $this->totals;
        }

        $orders = collect($this->orders());
        $sales = $this->sales();
        $sum = fn (Collection $set, string $key): float => round((float) $set->sum($key), 2);

        // Ended without a sale: their costs are money lost.
        $lost = $orders->filter(fn (array $order): bool => self::isLost($order));
        $lostCost = $sum($lost, 'order_cost');
        $recovered = round(array_sum($this->returnChargesRecovered()), 2);
        $damaged = round(array_sum($this->damagedReturnsValue()), 2);
        $loss = round($lostCost - $recovered + $damaged, 2);

        $revenue = $sum($sales, 'revenue');
        $cogs = $sum($sales, 'cogs');
        $orderCost = $sum($sales, 'order_cost');
        $commission = $sum($sales, 'commission');
        $gross = round($revenue - $cogs - $orderCost - $commission, 2);
        $expenses = $this->expenseTotal();
        $net = round($gross - $expenses - $loss, 2);

        $buckets = [];

        foreach (array_keys(self::bucketLabels()) as $bucket) {
            $set = $orders->where('bucket', $bucket);
            $buckets[$bucket] = ['count' => $set->count(), 'value' => $sum($set, 'total')];
        }

        $pending = $orders->filter(fn (array $order): bool => self::isPending($order['bucket']));

        return $this->totals = [
            'orders' => $sales->count(),
            'all_orders' => $orders->count(),
            'sales' => $sum($sales, 'total'),
            'vat' => $sum($sales, 'vat'),
            'revenue' => $revenue,
            'delivery_charge' => $sum($sales, 'delivery_charge'),
            'cogs' => $cogs,
            'courier_cost' => $sum($sales, 'courier_cost'),
            'cod_charge' => $sum($sales, 'cod_charge'),
            'other_cost' => $sum($sales, 'other_cost'),
            'order_cost' => $orderCost,
            'commission' => $commission,
            'cost' => round($cogs + $orderCost + $commission, 2),
            'gross_profit' => $gross,
            'expenses' => $expenses,
            'supplier_expenses' => $this->supplierExpenseTotal(),
            'reseller_payouts' => $this->resellerPayoutTotal(),
            'lost_cost' => $lostCost,
            'return_recovered' => $recovered,
            'damaged_value' => $damaged,
            'loss' => $loss,
            'net_profit' => $net,
            'margin' => $revenue > 0 ? round($net / $revenue * 100, 1) : null,
            'paid' => $sum($sales, 'paid'),
            'due' => $sum($sales, 'due'),
            'quantity' => (int) $sales->sum('quantity'),
            'returned_quantity' => (int) $sales->sum('returned_quantity') + (int) $orders->where('bucket', self::RETURNED)->where('accounted', false)->sum('quantity'),
            'delivered_orders' => $buckets[self::DELIVERED]['count'],
            'delivered_value' => $buckets[self::DELIVERED]['value'],
            'pending_orders' => $pending->count(),
            'pending_value' => $sum($pending, 'total'),
            'returned_orders' => $buckets[self::RETURNED]['count'],
            'returned_value' => $buckets[self::RETURNED]['value'],
            'cancelled_orders' => $buckets[self::CANCELLED]['count'],
            'cancelled_value' => $buckets[self::CANCELLED]['value'],
            'buckets' => $buckets,
        ];
    }

    /**
     * Sales, costs, expenses, loss and profit of each day, keyed by the date. The days add up to totals().
     * Every day of the period appears, also those with nothing.
     *
     * @return array<string, array{orders: int, sales: float, cost: float, expenses: float, loss: float, profit: float}>
     */
    public function daily(): array
    {
        $days = [];

        for ($day = $this->from->copy()->startOfDay(); $day->lte($this->to); $day = $day->addDay()) {
            $days[$day->toDateString()] = ['orders' => 0, 'sales' => 0.0, 'cost' => 0.0, 'expenses' => 0.0, 'loss' => 0.0, 'profit' => 0.0];
        }

        $add = function (string $date, array $amounts) use (&$days): void {
            foreach ($amounts as $key => $amount) {
                if (isset($days[$date])) {
                    $days[$date][$key] = round($days[$date][$key] + $amount, 2);
                }
            }
        };

        $recovered = $this->returnChargesRecovered();
        $damaged = $this->damagedReturnsValue();

        foreach ($this->orders() as $order) {
            if ($order['accounted']) {
                $add($order['date'], ['orders' => 1, 'sales' => $order['total'], 'cost' => $order['cost'], 'profit' => $order['profit']]);
            }

            $loss = (self::isLost($order) ? $order['order_cost'] : 0.0) - ($recovered[$order['id']] ?? 0.0) + ($damaged[$order['id']] ?? 0.0);

            if ($loss != 0.0) {
                $add($order['date'], ['loss' => $loss, 'profit' => -$loss]);
            }
        }

        foreach ($this->businessExpenses() as $expense) {
            $date = substr((string) $expense->expense_date, 0, 10);
            $add($date, ['expenses' => (float) $expense->amount, 'profit' => -(float) $expense->amount]);
        }

        foreach ($days as $date => $values) {
            $days[$date]['orders'] = (int) $values['orders'];
        }

        return $days;
    }

    /** @param  array<string, mixed>  $order  an order that ended without a sale: its costs are money lost */
    private static function isLost(array $order): bool
    {
        return in_array($order['status'], [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED], true);
    }

    /** Business expenses of the period: everything except what was paid for a supplier or as a reseller's profit. */
    public function expenseTotal(): float
    {
        return round((float) $this->businessExpenses()->sum('amount'), 2);
    }

    /** Paid for a supplier (shipping, ads): it is settled in his account, not an expense of the business. */
    public function supplierExpenseTotal(): float
    {
        return round((float) $this->allExpenses()->filter(fn (object $expense): bool => $this->isSupplierExpense($expense))->sum('amount'), 2);
    }

    /** Resellers' withdrawals paid in the period: their profit is already a cost of the orders that earned it. */
    public function resellerPayoutTotal(): float
    {
        return round((float) $this->allExpenses()->filter(fn (object $expense): bool => (bool) $expense->reseller_payout)->sum('amount'), 2);
    }

    /** @return array<int, array{name: string, amount: float, count: int}> */
    public function expensesByCategory(): array
    {
        $expenses = $this->businessExpenses();
        $names = ExpenseCategory::query()->whereIn('id', $expenses->pluck('expense_category_id')->filter()->unique()->all())->pluck('name', 'id');

        return $expenses
            ->groupBy(fn (object $expense): int => (int) $expense->expense_category_id)
            ->map(fn (Collection $set, int $category): array => [
                'name' => $names[$category] ?? __('No category'),
                'amount' => round((float) $set->sum('amount'), 2),
                'count' => $set->count(),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * Sales and profit per day, or per month when the period is long. Every day/month of the period appears,
     * also those without sales.
     *
     * @return array{step: string, points: array<string, array{sales: float, profit: float, orders: int}>}
     */
    public function trend(): array
    {
        $step = $this->from->diffInDays($this->to) > 62 ? 'month' : 'day';
        $key = fn (string $date): string => $step === 'month' ? substr($date, 0, 7) : $date;
        $points = [];

        for ($day = $this->from->copy()->startOfDay(); $day->lte($this->to); $day = $day->addDay()) {
            $points[$key($day->toDateString())] ??= ['sales' => 0.0, 'profit' => 0.0, 'orders' => 0];
        }

        foreach ($this->sales() as $order) {
            $bucket = $key($order['date']);

            if (! isset($points[$bucket])) {
                continue;
            }

            $points[$bucket]['sales'] = round($points[$bucket]['sales'] + $order['total'], 2);
            $points[$bucket]['profit'] = round($points[$bucket]['profit'] + $order['profit'], 2);
            $points[$bucket]['orders']++;
        }

        return ['step' => $step, 'points' => $points];
    }

    /** @return array<int, array<string, mixed>> sales per division, biggest first */
    public function byDivision(): array
    {
        return $this->group(
            collect($this->orders()),
            fn (array $order): string => $order['division'] ?? self::UNKNOWN_REGION,
            fn (string $division): string => $division === self::UNKNOWN_REGION ? __('Address not recognised') : __($division),
        );
    }

    /** @return array<int, array<string, mixed>> the districts with the most sales */
    public function byDistrict(int $limit = 15): array
    {
        return array_slice($this->group(
            collect($this->orders())->filter(fn (array $order): bool => $order['district'] !== null),
            fn (array $order): string => (string) $order['district'],
            fn (string $district): string => __($district),
            fn (string $district): array => ['division' => __((string) DivisionResolver::divisionOf($district))],
        ), 0, $limit);
    }

    /** @return array<int, array<string, mixed>> sales per channel (admin, storefront, reseller portal...) */
    public function bySource(): array
    {
        return $this->group(
            collect($this->orders()),
            fn (array $order): string => $order['source'] !== '' ? $order['source'] : Order::SOURCE_ADMIN,
            fn (string $source): string => __(Order::SOURCES[$source] ?? (string) str($source)->headline()),
        );
    }

    /**
     * How each courier delivered the period's orders: parcels, delivered, returned, success rate and charges.
     *
     * @return array<int, array<string, mixed>>
     */
    public function byCourier(): array
    {
        $orders = collect($this->orders())->filter(fn (array $order): bool => $order['courier_provider_id'] !== null || $order['delivery_method'] !== Order::DELIVERY_COURIER);
        $names = CourierProvider::query()->whereIn('id', $orders->pluck('courier_provider_id')->filter()->unique()->all())->pluck('name', 'id');

        return $orders
            ->groupBy(fn (array $order): string => $order['delivery_method'] !== Order::DELIVERY_COURIER
                ? 'method:'.$order['delivery_method']
                : 'provider:'.$order['courier_provider_id'])
            ->map(function (Collection $set, string $key) use ($names): array {
                [$kind, $id] = explode(':', $key, 2);
                $delivered = $set->where('bucket', self::DELIVERED)->count();
                $returned = $set->where('bucket', self::RETURNED)->count();
                $finished = $delivered + $returned;

                return [
                    'name' => $kind === 'method'
                        ? ($id === Order::DELIVERY_INSTANT ? __('Instant delivery') : __('Office pickup'))
                        : ($names[(int) $id] ?? __('Unknown courier')),
                    'parcels' => $set->count(),
                    'delivered' => $delivered,
                    'returned' => $returned,
                    'success' => $finished > 0 ? round($delivered / $finished * 100, 1) : null,
                    'cost' => round((float) $set->sum('courier_cost') + (float) $set->sum('cod_charge'), 2),
                ];
            })
            ->sortByDesc('parcels')
            ->values()
            ->all();
    }

    /** @return array<int, array{name: string, count: int, amount: float}> how the period's sales were paid */
    public function byPayment(): array
    {
        $payments = OrderPayment::query()
            ->whereIn('order_id', $this->sales()->pluck('id')->all())
            ->toBase()
            ->groupBy('method')
            ->selectRaw('method, count(*) as payments, sum(amount) as amount')
            ->get();

        $rows = $payments
            ->map(fn (object $payment): array => [
                'name' => __(OrderPayment::methodLabel($payment->method)),
                'count' => (int) $payment->payments,
                'amount' => round((float) $payment->amount, 2),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();

        $due = $this->totals()['due'];

        if ($due > 0) {
            $rows[] = ['name' => __('Not paid yet'), 'count' => $this->sales()->filter(fn (array $order): bool => $order['due'] > 0)->count(), 'amount' => $due];
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> the products that sold the most money */
    public function topProducts(int $limit = 10): array
    {
        $rows = OrderItem::query()
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('order_items.order_id', $this->sales()->pluck('id')->all())
            ->toBase()
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id as product_id, sum(order_items.quantity) as quantity, sum(order_items.subtotal) as amount, sum(order_items.quantity * coalesce(order_items.unit_cost, products.cost_price, 0)) as cogs')
            ->orderByDesc('amount')
            ->limit($limit)
            ->get();

        $names = Product::query()->withTrashed()->whereIn('id', $rows->pluck('product_id')->all())->pluck('name', 'id');

        return $rows
            ->map(fn (object $row): array => [
                'product_id' => (int) $row->product_id,
                'name' => (string) ($names[$row->product_id] ?? __('Deleted product')),
                'quantity' => (int) $row->quantity,
                'amount' => round((float) $row->amount, 2),
                'profit' => round((float) $row->amount - (float) $row->cogs, 2),
            ])
            ->all();
    }

    /** @return array<int, array<string, mixed>> the customers who bought the most */
    public function topCustomers(int $limit = 10): array
    {
        return $this->sales()
            ->filter(fn (array $order): bool => $order['customer_id'] !== null)
            ->groupBy('customer_id')
            ->map(fn (Collection $set): array => [
                'name' => $set->first()['customer'],
                'phone' => $set->first()['phone'],
                'orders' => $set->count(),
                'amount' => round((float) $set->sum('total'), 2),
                'due' => round((float) $set->sum('due'), 2),
                'profit' => round((float) $set->sum('profit'), 2),
            ])
            ->sortByDesc('amount')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Orders grouped by a key of each: how many, their value, the counted sales and profit, delivered and returned.
     *
     * @param  Collection<int, array<string, mixed>>  $orders
     * @param  callable(array<string, mixed>): string  $keyBy
     * @param  callable(string): string  $label
     * @param  (callable(string): array<string, mixed>)|null  $extra
     * @return array<int, array<string, mixed>>
     */
    private function group(Collection $orders, callable $keyBy, callable $label, ?callable $extra = null): array
    {
        $salesTotal = (float) $this->totals()['sales'];

        return $orders
            ->groupBy($keyBy)
            ->map(function (Collection $set, string|int $key) use ($label, $extra, $salesTotal): array {
                $sales = $set->where('accounted', true);
                $amount = round((float) $sales->sum('total'), 2);

                return [
                    'name' => $label((string) $key),
                    ...($extra === null ? [] : $extra((string) $key)),
                    'orders' => $sales->count(),
                    'sales' => $amount,
                    'share' => $salesTotal > 0 ? round($amount / $salesTotal * 100, 1) : 0.0,
                    'profit' => round((float) $sales->sum('profit'), 2),
                    'delivered' => $set->where('bucket', self::DELIVERED)->count(),
                    'returned' => $set->where('bucket', self::RETURNED)->count(),
                    'pending' => $set->filter(fn (array $order): bool => self::isPending($order['bucket']))->count(),
                ];
            })
            ->sortByDesc('sales')
            ->values()
            ->all();
    }

    private function orderQuery(): Builder
    {
        return Order::query()
            ->whereDate('orders.order_date', '>=', $this->from->toDateString())
            ->whereDate('orders.order_date', '<=', $this->to->toDateString())
            ->when($this->productId !== null, fn (Builder $query): Builder => $query->whereIn(
                'orders.id',
                OrderItem::query()->where('order_items.product_id', $this->productId)->select('order_items.order_id'),
            ));
    }

    /** @return array{division: ?string, district: ?string} from the courier's address, the order's own, the customer's, or the order note */
    private function region(DivisionResolver $resolver, ?string $bookingAddress, object $order): array
    {
        $note = preg_match('/Delivery address:\s*(.+)/u', (string) $order->note, $match) ? $match[1] : null;

        foreach ([$bookingAddress, $order->delivery_address, $this->customers[$order->customer_id]['address'] ?? null, $note] as $address) {
            $region = $resolver->resolve($address);

            if ($region['district'] !== null) {
                return $region;
            }
        }

        return $resolver->resolve(null, $order->shipping_zone);
    }

    /** @return array<int, float> order id => return charges taken back from the reseller, on orders that ended without a sale */
    private function returnChargesRecovered(): array
    {
        if ($this->recovered !== null) {
            return $this->recovered;
        }

        $ids = array_keys(array_filter($this->orders(), fn (array $order): bool => self::isLost($order)));

        if ($ids === []) {
            return $this->recovered = [];
        }

        // Charges are stored as negative movements of the reseller's deposit.
        return $this->recovered = ResellerDepositEntry::query()
            ->whereIn('order_id', $ids)
            ->where('type', ResellerDepositEntry::TYPE_RETURN_CHARGE)
            ->toBase()
            ->groupBy('order_id')
            ->selectRaw('order_id, sum(amount) as amount')
            ->pluck('amount', 'order_id')
            ->map(fn (mixed $amount): float => round(-(float) $amount, 2))
            ->all();
    }

    /** @return array<int, float> order id => cost of the goods customers sent back damaged */
    private function damagedReturnsValue(): array
    {
        if ($this->damaged !== null) {
            return $this->damaged;
        }

        $orderIds = array_keys($this->orders());

        // They are valued at cost price, so only people who may see it get them in the loss.
        if ($orderIds === [] || ! User::currentCanSeeCostPrice()) {
            return $this->damaged = [];
        }

        $movements = StockMovement::query()
            ->where('type', 'damage')
            ->where('damage_source', StockMovement::DAMAGE_SOURCE_CUSTOMER_RETURN)
            ->where('reference_type', Order::class)
            ->whereIn('reference_id', $orderIds)
            ->toBase()
            ->get(['reference_id', 'product_id', 'quantity']);

        if ($movements->isEmpty()) {
            return $this->damaged = [];
        }

        $unitCosts = OrderItem::query()
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('order_items.order_id', $movements->pluck('reference_id')->unique()->all())
            ->toBase()
            ->get(['order_items.order_id', 'order_items.product_id', 'order_items.unit_cost', 'products.cost_price'])
            ->mapWithKeys(fn (object $line): array => [$line->order_id.':'.$line->product_id => (float) ($line->unit_cost ?? $line->cost_price ?? 0)]);

        return $this->damaged = $movements
            ->groupBy('reference_id')
            ->map(fn (Collection $set): float => round($set->sum(fn (object $movement): float => abs((int) $movement->quantity) * (float) ($unitCosts[$movement->reference_id.':'.$movement->product_id] ?? 0)), 2))
            ->all();
    }

    /** @return Collection<int, object> */
    private function allExpenses(): Collection
    {
        if ($this->expenses !== null) {
            return $this->expenses;
        }

        $payouts = ResellerPayoutExpenses::ids();

        return $this->expenses = Expense::query()
            ->whereDate('expense_date', '>=', $this->from->toDateString())
            ->whereDate('expense_date', '<=', $this->to->toDateString())
            ->toBase()
            ->get(['id', 'amount', 'expense_category_id', 'expense_date', 'supplier_id', 'supplier_cost_type'])
            ->each(function (object $expense) use ($payouts): void {
                $expense->reseller_payout = isset($payouts[(int) $expense->id]);
            });
    }

    /** @return Collection<int, object> */
    private function businessExpenses(): Collection
    {
        return $this->allExpenses()->reject(fn (object $expense): bool => $this->isSupplierExpense($expense) || $expense->reseller_payout)->values();
    }

    private function isSupplierExpense(object $expense): bool
    {
        return $expense->supplier_id !== null && filled($expense->supplier_cost_type);
    }
}
