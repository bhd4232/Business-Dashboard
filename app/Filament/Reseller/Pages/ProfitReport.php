<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\Order;
use App\Models\ResellerCommission;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerExpense;
use App\Support\BanglaDigits;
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
     * @return list<array{label: string, orders: int, sales: string, profit: string, expenses: string, return_cost: string, net_profit: string, delivered: int, returned: int, return_rate: string}>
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
                'return_cost' => MoneyFormatter::screenCurrency($figures['return_cost'], $currency),
                'net_profit' => MoneyFormatter::screenCurrency($figures['profit'] - $figures['return_cost'] - $figures['expenses'], $currency),
                'delivered' => $figures['delivered'],
                'returned' => $figures['returned'],
                'return_rate' => $closed > 0
                    ? BanglaDigits::number(round($figures['returned'] / $closed * 100)).'%'
                    : '—',
            ];
        }, $ranges);
    }

    /** @return array{orders: int, sales: float, profit: float, expenses: float, return_cost: float, delivered: int, returned: int} */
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
        // recorded them; net profit = commission profit - return cost - expenses.
        $expenses = (float) ResellerExpense::query()
            ->where('customer_id', $resellerId)
            ->whereBetween('expense_date', [$fromDate, $toDate])
            ->sum('amount');

        // What the reseller bore for these orders besides the products: the return charge, the delivery charge of an
        // extra parcel, and the delivery charge a returned zero-condition order keeps (it is not credited back).
        $returnCost = -(float) ResellerDepositEntry::query()
            ->where('customer_id', $resellerId)
            ->whereIn('type', [ResellerDepositEntry::TYPE_RETURN_CHARGE, ResellerDepositEntry::TYPE_EXTRA_SHIPMENT])
            ->whereIn('order_id', $ownOrders()->select('id'))
            ->sum('amount')
            + (float) $ownOrders()
                ->where('status', Order::STATUS_RETURNED)
                ->where('reseller_zero_condition', true)
                ->whereIn('id', ResellerDepositEntry::query()->where('type', ResellerDepositEntry::TYPE_RETURN_CREDIT)->select('order_id'))
                ->sum('shipping_fee');

        return [
            'orders' => $accounted->count(),
            'sales' => (float) $accounted->sum(fn (Order $order): float => $order->buyerTotal()),
            'profit' => $profit,
            'expenses' => $expenses,
            'return_cost' => round($returnCost, 2),
            'delivered' => $ownOrders()->delivered()->count(),
            'returned' => $ownOrders()->where('status', Order::STATUS_RETURNED)->count(),
        ];
    }
}
