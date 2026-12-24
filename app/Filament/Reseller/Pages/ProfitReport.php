<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\Order;
use App\Models\ResellerCommission;
use App\Models\ResellerExpense;
use App\Support\MoneyFormatter;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 2: profit report for this reseller only — sales, profit
 * (commission, cancelled excluded), delivered/returned counts and the
 * return rate for this month, last month and the last 30 days. Every
 * figure is scoped to reseller_customer_id / the reseller's own
 * commission rows; no cost or base price is shown. The Earnings page
 * already had the commission history and monthly totals; this adds the
 * sales and return picture next to the profit. Own expenses and net
 * profit live on the Expenses page.
 */
class ProfitReport extends Page
{
    use ForApprovedResellers;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 17;

    protected string $view = 'filament.reseller.pages.profit-report';

    public static function getNavigationLabel(): string
    {
        return __('Profit report');
    }

    public function getTitle(): string
    {
        return __('Profit report');
    }

    /**
     * @return list<array{label: string, orders: int, sales: string, profit: string, expenses: string, net_profit: string, delivered: int, returned: int, return_rate: string}>
     */
    public function periods(): array
    {
        $currency = $this->currency();
        $now = now();

        $ranges = [
            [__('This month'), $now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            [__('Last month'), $now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            [__('Last 30 days'), $now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        ];

        return array_map(function (array $range) use ($currency): array {
            [$label, $from, $to] = $range;
            $figures = $this->figuresFor($from, $to);
            $closed = $figures['delivered'] + $figures['returned'];

            return [
                'label' => $label,
                'orders' => $figures['orders'],
                'sales' => MoneyFormatter::screenCurrency($figures['sales'], $currency),
                'profit' => MoneyFormatter::screenCurrency($figures['profit'], $currency),
                'expenses' => MoneyFormatter::screenCurrency($figures['expenses'], $currency),
                'net_profit' => MoneyFormatter::screenCurrency($figures['profit'] - $figures['expenses'], $currency),
                'delivered' => $figures['delivered'],
                'returned' => $figures['returned'],
                'return_rate' => $closed > 0
                    ? round($figures['returned'] / $closed * 100).'%'
                    : '—',
            ];
        }, $ranges);
    }

    /** @return array{orders: int, sales: float, profit: float, expenses: float, delivered: int, returned: int} */
    protected function figuresFor(Carbon $from, Carbon $to): array
    {
        $resellerId = (int) $this->reseller()->getKey();
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $ownOrders = fn (): Builder => Order::query()
            ->where('reseller_customer_id', $resellerId)
            ->whereBetween('order_date', [$fromDate, $toDate]);

        $accounted = $ownOrders()
            ->whereIn('status', Order::ACCOUNTED_STATUSES)
            ->with('items')
            ->get();

        $profit = (float) ResellerCommission::query()
            ->where('customer_id', $resellerId)
            ->where('status', '!=', ResellerCommission::STATUS_CANCELLED)
            ->whereHas('order', fn (Builder $query): Builder => $query
                ->where('reseller_customer_id', $resellerId)
                ->whereBetween('order_date', [$fromDate, $toDate]))
            ->sum('amount');

        // Own expenses in the same period, by the date the reseller
        // recorded them; net profit = commission profit - expenses.
        $expenses = (float) ResellerExpense::query()
            ->where('customer_id', $resellerId)
            ->whereBetween('expense_date', [$fromDate, $toDate])
            ->sum('amount');

        return [
            'orders' => $accounted->count(),
            'sales' => (float) $accounted->sum(fn (Order $order): float => $order->buyerTotal()),
            'profit' => $profit,
            'expenses' => $expenses,
            'delivered' => $ownOrders()->where('status', Order::STATUS_COMPLETED)->count(),
            'returned' => $ownOrders()->where('status', Order::STATUS_RETURNED)->count(),
        ];
    }
}
