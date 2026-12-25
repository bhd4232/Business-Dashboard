<?php

namespace App\Reports\Figures;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The order lines of one period with what each one sold and cost, for the product reports. Everything about the
 * order (whether it counts as a sale, where it stands, who bought, which division) is SalesFigures', so the
 * product reports and the Sales report cannot disagree.
 *
 * A line's money is its own: quantity × price, and quantity × the cost price at the time of sale. Delivery,
 * discount, courier charges and reseller commission belong to a whole order and are not split between products.
 */
final class ProductFigures
{
    public readonly SalesFigures $orders;

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $lines = [];

    public function __construct(
        public readonly CarbonInterface $from,
        public readonly CarbonInterface $to,
    ) {
        $this->orders = new SalesFigures($from, $to);
    }

    /**
     * Every order line of the period, any order status, of all products or of one.
     *
     * @return array<int, array{product_id: int, variant_id: ?int, variant_label: ?string, order: array<string, mixed>,
     *     quantity: int, returned: int, unit_price: float, amount: float, cost: float}>
     */
    public function lines(?int $productId = null): array
    {
        return $this->lines[(string) $productId] ??= $this->load($productId);
    }

    /**
     * What a set of lines adds up to. Orders, units, amount and cost are of the orders that count as sales;
     * returned and pending units are of every line that is returned or still open.
     *
     * @param  iterable<array<string, mixed>>  $lines
     * @return array{orders: int, units: int, returned: int, pending: int, amount: float, cost: float, profit: float}
     */
    public static function sum(iterable $lines): array
    {
        $orders = [];
        $units = $returned = $pending = 0;
        $amount = $cost = 0.0;

        foreach ($lines as $line) {
            $order = $line['order'];
            $returned += $line['returned'];

            if (SalesFigures::isPending($order['bucket'])) {
                $pending += $line['quantity'];
            }

            if (! $order['accounted']) {
                continue;
            }

            $orders[$order['id']] = true;
            $units += $line['quantity'];
            $amount += $line['amount'];
            $cost += $line['cost'];
        }

        return [
            'orders' => count($orders),
            'units' => $units,
            'returned' => $returned,
            'pending' => $pending,
            'amount' => round($amount, 2),
            'cost' => round($cost, 2),
            'profit' => round($amount - $cost, 2),
        ];
    }

    /**
     * Units and sales per day, or per month when the period is long (the same steps as the Sales report).
     *
     * @param  iterable<array<string, mixed>>  $lines
     * @return array{step: string, points: array<string, array{units: int, amount: float}>}
     */
    public function trend(iterable $lines): array
    {
        $step = $this->from->diffInDays($this->to) > 62 ? 'month' : 'day';
        $key = fn (string $date): string => $step === 'month' ? substr($date, 0, 7) : $date;
        $points = [];

        for ($day = $this->from->copy()->startOfDay(); $day->lte($this->to); $day = $day->addDay()) {
            $points[$key($day->toDateString())] ??= ['units' => 0, 'amount' => 0.0];
        }

        foreach ($lines as $line) {
            $bucket = $key($line['order']['date']);

            if (! $line['order']['accounted'] || ! isset($points[$bucket])) {
                continue;
            }

            $points[$bucket]['units'] += $line['quantity'];
            $points[$bucket]['amount'] = round($points[$bucket]['amount'] + $line['amount'], 2);
        }

        return ['step' => $step, 'points' => $points];
    }

    /**
     * The products of these lines, trashed ones included (their sales stay part of the history).
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Product>
     */
    public static function products(array $ids): Collection
    {
        return Product::query()->withTrashed()->with('category')->whereKey($ids)->get()->keyBy('id');
    }

    /** @return array<int, array<string, mixed>> */
    private function load(?int $productId): array
    {
        $rows = OrderItem::query()
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('order_items.order_id', Order::query()
                ->whereDate('orders.order_date', '>=', $this->from->toDateString())
                ->whereDate('orders.order_date', '<=', $this->to->toDateString())
                ->select('orders.id'))
            ->when($productId !== null, fn (Builder $query): Builder => $query->where('order_items.product_id', $productId))
            ->orderBy('order_items.order_id')
            ->orderBy('order_items.id')
            ->toBase()
            ->get([
                'order_items.order_id', 'order_items.product_id', 'order_items.product_variant_id',
                'order_items.variant_label', 'order_items.quantity', 'order_items.returned_quantity',
                'order_items.unit_price', 'order_items.unit_cost', 'order_items.subtotal', 'products.cost_price',
            ]);

        if ($rows->isEmpty()) {
            return [];
        }

        // Only the orders this product is on: a product page over all time must not read every order.
        $figures = $productId === null ? $this->orders : new SalesFigures($this->from, $this->to, $productId);
        $orders = $figures->orders();
        $lines = [];

        foreach ($rows as $row) {
            $order = $orders[(int) $row->order_id] ?? null;

            if ($order === null) {
                continue;
            }

            $quantity = (int) $row->quantity;

            $lines[] = [
                'product_id' => (int) $row->product_id,
                'variant_id' => $row->product_variant_id ? (int) $row->product_variant_id : null,
                'variant_label' => $row->variant_label,
                'order' => $order,
                'quantity' => $quantity,
                // The Sales report's rule: pieces marked returned on a counted order, all of a returned order.
                'returned' => $order['accounted']
                    ? (int) $row->returned_quantity
                    : ($order['bucket'] === SalesFigures::RETURNED ? $quantity : 0),
                'unit_price' => (float) $row->unit_price,
                'amount' => round((float) $row->subtotal, 2),
                'cost' => round($quantity * (float) ($row->unit_cost ?? $row->cost_price ?? 0), 2),
            ];
        }

        return $lines;
    }
}
