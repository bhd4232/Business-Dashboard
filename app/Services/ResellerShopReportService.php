<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ResellerCommission;
use App\Models\ResellerDepositEntry;
use App\Models\ResellerExpense;
use App\Models\ResellerProduct;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * One reseller's own figures: the portal's Profit report and Stock insight pages and the StorX panel both read them
 * here. Everything is scoped to the reseller; no cost or base price is in it.
 */
class ResellerShopReportService
{
    /** @return array<string, array{0: Carbon, 1: Carbon}> */
    public function ranges(): array
    {
        $now = now();

        return [
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'last_30_days' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        ];
    }

    /**
     * Sales and profit (cancelled excluded) by the order's date, expenses by the date the reseller gave. Return cost is
     * what they bore for these orders besides the products, and net profit is profit - return cost - expenses. The return
     * rate is a percentage of the finished orders, null while there are none.
     *
     * @return array{orders: int, sales: float, profit: float, expenses: float, return_cost: float, net_profit: float, delivered: int, returned: int, return_rate: int|null}
     */
    public function figures(Customer $reseller, Carbon $from, Carbon $to): array
    {
        $id = (int) $reseller->getKey();
        $between = fn (Builder $query, string $column): Builder => $query
            ->whereDate($column, '>=', $from->toDateString())->whereDate($column, '<=', $to->toDateString());
        $orders = fn (): Builder => $between(Order::query()->where('reseller_customer_id', $id), 'order_date');

        $accounted = $orders()->whereIn('status', Order::ACCOUNTED_STATUSES)->with('items')->get();
        $profit = (float) ResellerCommission::query()
            ->where('customer_id', $id)
            ->where('status', '!=', ResellerCommission::STATUS_CANCELLED)
            ->whereHas('order', fn (Builder $query): Builder => $between($query->where('reseller_customer_id', $id), 'order_date'))
            ->sum('amount');
        $expenses = (float) $between(ResellerExpense::query()->where('customer_id', $id), 'expense_date')->sum('amount');
        // The return charge, the delivery charge of an extra parcel, and the delivery charge a returned zero-condition
        // order keeps (it is not credited back).
        $returnCost = -(float) ResellerDepositEntry::query()
            ->where('customer_id', $id)
            ->whereIn('type', [ResellerDepositEntry::TYPE_RETURN_CHARGE, ResellerDepositEntry::TYPE_EXTRA_SHIPMENT])
            ->whereIn('order_id', $orders()->select('id'))
            ->sum('amount')
            + (float) $orders()
                ->where('status', Order::STATUS_RETURNED)
                ->where('reseller_zero_condition', true)
                ->whereIn('id', ResellerDepositEntry::query()->where('type', ResellerDepositEntry::TYPE_RETURN_CREDIT)->select('order_id'))
                ->sum('shipping_fee');
        $delivered = $orders()->delivered()->count();
        $returned = $orders()->where('status', Order::STATUS_RETURNED)->count();

        return [
            'orders' => $accounted->count(),
            'sales' => round((float) $accounted->sum(fn (Order $order): float => $order->buyerTotal()), 2),
            'profit' => round($profit, 2),
            'expenses' => round($expenses, 2),
            'return_cost' => round($returnCost, 2),
            'net_profit' => round($profit - $returnCost - $expenses, 2),
            'delivered' => $delivered,
            'returned' => $returned,
            'return_rate' => $delivered + $returned > 0 ? (int) round($returned / ($delivered + $returned) * 100) : null,
        ];
    }

    /** @return Builder<Product> the products this reseller picked for their store */
    public function pickedProducts(Customer $reseller): Builder
    {
        return Product::query()->whereIn('id', ResellerProduct::query()
            ->where('customer_id', $reseller->getKey())
            ->where('is_active', true)
            ->select('product_id'));
    }

    /** @return array<int, int> pieces of each product this reseller sold in the last 30 days, never anyone else's sales */
    public function soldLast30Days(Customer $reseller): array
    {
        return OrderItem::query()
            ->whereHas('order', fn (Builder $query): Builder => $query
                ->where('reseller_customer_id', $reseller->getKey())
                ->whereIn('status', Order::ACCOUNTED_STATUSES)
                ->where('order_date', '>=', now()->subDays(30)->toDateString()))
            ->selectRaw('product_id, SUM(quantity) as pieces')
            ->groupBy('product_id')
            ->pluck('pieces', 'product_id')
            ->map(fn ($pieces): int => (int) $pieces)
            ->all();
    }

    /** How many days the stock lasts at the rate of the last 30 days; null when out of stock or nothing was sold. */
    public function daysLeft(int $stock, int $sold): ?int
    {
        return $stock > 0 && $sold > 0 ? (int) floor($stock / ($sold / 30)) : null;
    }
}
