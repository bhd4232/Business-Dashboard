<?php

namespace App\Reports\Definitions;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Reports\Figures\ProductFigures;
use App\Reports\Figures\ProductHistory;
use App\Reports\Figures\ProductStockCheck;
use App\Reports\Figures\SalesFigures;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportLinks;
use App\Reports\ReportMetric;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * One product over a period: how much of it was sold and for how much, what it cost and earned, who bought it,
 * where it went, and every order line it was on. Orders and their status come from SalesFigures, so the counts
 * agree with the Sales report; money is the product's own line (see ProductFigures). A product in Trash keeps its
 * history.
 */
class ProductReport extends ReportDefinition
{
    /** @var array<string, ProductFigures> */
    private array $figures = [];

    /** @var array<int, ?Product> */
    private array $products = [];

    public function key(): string
    {
        return 'product';
    }

    public function title(): string
    {
        return __('Product report');
    }

    public function description(): string
    {
        return __('One product: how much it sold, who bought it and every order it was on.');
    }

    public function group(): string
    {
        return self::GROUP_SALES;
    }

    public function icon(): string
    {
        return 'heroicon-o-cube';
    }

    public function filename(): string
    {
        return 'product-report';
    }

    public function emptyHeading(): string
    {
        return __('No orders with this product in this period');
    }

    public function usesProduct(): bool
    {
        return true;
    }

    public function notice(ReportFilters $filters): ?string
    {
        if ($filters->productId === null) {
            return __('Choose a product to see its report.');
        }

        return $this->product($filters) === null ? __('This product was not found.') : null;
    }

    /** Which product the report is about, for headings and files: "Name · SKU", marked when it is in Trash. */
    public function subject(ReportFilters $filters): ?string
    {
        $product = $this->product($filters);

        if ($product === null) {
            return null;
        }

        $subject = collect([$product->name, $product->sku])->filter()->implode(' · ');

        return $product->trashed() ? $subject.' ('.__('In Trash').')' : $subject;
    }

    public function defaultViewLabel(): string
    {
        return __('Sales');
    }

    public function views(): array
    {
        return [
            'delivered' => __('Delivered'),
            'pending' => __('Pending'),
            'returned' => __('Returned'),
            'all' => __('All orders'),
        ];
    }

    public function metrics(ReportFilters $filters): array
    {
        $product = $this->product($filters);

        if ($product === null) {
            return [];
        }

        $lines = $this->lines($filters);
        $sum = ProductFigures::sum($lines);
        $customers = collect($lines)
            ->filter(fn (array $line): bool => $line['order']['accounted'] && $line['order']['customer_id'] !== null)
            ->unique(fn (array $line): int => $line['order']['customer_id'])
            ->count();
        $view = fn (string $view): string => ReportLinks::report($this->key(), $filters, ['product_id' => $product->getKey(), 'view' => $view]);

        $metrics = [
            ReportMetric::money('sales', __('Sales'), $sum['amount'])
                ->icon('heroicon-o-shopping-bag')
                ->tone('primary')
                ->lead()
                ->sub(':product', ['product' => $this->subject($filters)])
                ->hint(__('Price times quantity of this product on confirmed, processing and completed orders. Delivery charge and discount belong to the whole order and are not counted here.')),
            ReportMetric::number('units', __('Units sold'), $sum['units'])
                ->icon('heroicon-o-cube')
                ->tone('primary')
                ->hint(__('Pieces on confirmed, processing and completed orders, also the ones marked returned later. An order counts here even if its pieces were never taken out of stock: see "Units sold and stock taken out".')),
            ReportMetric::number('orders', __('Orders'), $sum['orders'])
                ->icon('heroicon-o-document-text'),
            ReportMetric::number('customers', __('Customers'), $customers)
                ->icon('heroicon-o-users')
                ->hint(__('Different customers who bought it. An order without a customer is not counted.')),
            ReportMetric::money('average_price', __('Average selling price'), $sum['units'] > 0 ? $sum['amount'] / $sum['units'] : null)
                ->icon('heroicon-o-tag'),
            ReportMetric::number('returned', __('Returned units'), $sum['returned'])
                ->icon('heroicon-o-arrow-path')
                ->tone($sum['returned'] > 0 ? 'danger' : 'gray')
                ->hint(__('Pieces marked as returned, and every piece of an order that came back.'))
                ->url($view('returned')),
            ReportMetric::number('pending', __('Pending units'), $sum['pending'])
                ->icon('heroicon-o-clock')
                ->tone('warning')
                ->hint(__('Pieces on orders waiting for confirmation, being prepared or with the courier.'))
                ->url($view('pending')),
            ReportMetric::number('stock', __('Current stock'), (int) $product->stock)
                ->icon('heroicon-o-archive-box')
                ->tone((int) $product->stock > 0 ? 'info' : 'danger')
                ->hint(__('The stock on hand now. It does not depend on the chosen dates.')),
        ];

        if (ProductHistory::canSeePurchases()) {
            $metrics[] = ReportMetric::number('coming', __('Pieces coming'), ProductHistory::comingPieces($product->getKey()))
                ->icon('heroicon-o-truck')
                ->tone('info')
                ->hint(__('Pieces bought and not received yet. It does not depend on the chosen dates.'));
        }

        if (! User::currentCanSeeCostPrice()) {
            return $metrics;
        }

        $profit = $sum['profit'];

        $metrics[] = ReportMetric::money('cost', __('Product cost'), $sum['cost'])
            ->icon('heroicon-o-calculator')
            ->tone('warning')
            ->hint(__('The cost price of the sold pieces, as it was when each order was saved.'));
        $metrics[] = ReportMetric::money('profit', $profit >= 0 ? __('Profit') : __('Loss'), abs($profit))
            ->icon($profit >= 0 ? 'heroicon-o-arrow-trending-up' : 'heroicon-o-arrow-trending-down')
            ->tone($profit >= 0 ? 'success' : 'danger')
            ->hint(__('Sales of the product minus its cost. Delivery charge, discount, courier charges and reseller commission belong to a whole order and are not taken off here.'));
        $metrics[] = ReportMetric::percent('margin', __('Margin'), $sum['amount'] > 0 ? $profit / $sum['amount'] * 100 : null)
            ->icon('heroicon-o-chart-pie');
        $metrics[] = ReportMetric::money('stock_value', __('Stock value'), $this->stockValue($product))
            ->icon('heroicon-o-banknotes')
            ->tone('info')
            ->hint(__('The stock on hand now at cost price.'));

        return $metrics;
    }

    public function charts(ReportFilters $filters): array
    {
        if ($this->product($filters) === null) {
            return [];
        }

        $lines = $this->lines($filters);
        $trend = $this->figures($filters)->trend($lines);
        $monthly = $trend['step'] === 'month';
        $labels = array_map(
            fn (string $key): string => $monthly ? Carbon::parse($key.'-01')->format('M Y') : Carbon::parse($key)->format('d M'),
            array_keys($trend['points']),
        );
        $divisions = collect($this->divisions($lines))->where('amount', '>', 0);

        return [
            ReportChart::line('units_trend', $monthly ? __('Units sold by month') : __('Units sold by day'))
                ->labels($labels)
                ->series(__('Units sold'), array_column($trend['points'], 'units'), ReportChart::COLOR_BLUE)
                ->overTime(),
            ReportChart::line('sales_trend', $monthly ? __('Sales by month') : __('Sales by day'))
                ->labels($labels)
                ->series(__('Sales'), array_column($trend['points'], 'amount'), ReportChart::COLOR_AQUA)
                ->overTime(),
            ReportChart::bar('divisions', __('Sales by division'))
                ->labels($divisions->pluck('name')->all())
                ->series(__('Sales'), $divisions->pluck('amount')->all(), ReportChart::COLOR_BLUE)
                ->horizontal()
                ->wide(),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        $product = $this->product($filters);

        if ($product === null) {
            return [];
        }

        $lines = $this->lines($filters);
        $canSeeCost = User::currentCanSeeCostPrice();
        $profit = fn (): array => $canSeeCost ? [ReportColumn::money('profit', __('Profit'))->sum()->signed()] : [];
        $buyers = $this->buyers($lines);
        $throughResellers = collect($buyers)->contains(fn (array $row): bool => $row['reseller'] !== null);

        $breakdowns = [
            ReportBreakdown::make('buyers', __('Who bought it'))
                ->columns([
                    ReportColumn::text('name', __('Customer')),
                    ReportColumn::text('phone', __('Phone'))->copyable(),
                    ...($throughResellers ? [ReportColumn::text('reseller', __('Reseller'))] : []),
                    ReportColumn::number('orders', __('Orders'))->sum(),
                    ReportColumn::number('units', __('Units'))->sum(),
                    ReportColumn::money('amount', __('Amount'))->sum(),
                    ReportColumn::date('last_order', __('Last order')),
                    ...$profit(),
                ])
                ->rows($buyers)
                ->bar('amount')
                ->wide(),
        ];

        if ($this->hasVariants($product, $lines)) {
            $breakdowns[] = ReportBreakdown::make('variants', __('Sales by variant'))
                ->columns([
                    ReportColumn::text('name', __('Variant'))->wrap(),
                    ReportColumn::number('units', __('Units'))->sum(),
                    ReportColumn::number('returned', __('Returned units'))->sum(),
                    ReportColumn::money('amount', __('Sales'))->sum(),
                    ...($canSeeCost ? [ReportColumn::money('cost', __('Product cost'))->sum()] : []),
                    ...$profit(),
                    ReportColumn::number('stock', __('Current stock')),
                ])
                ->rows($this->variantRows($product, $lines))
                ->bar('amount')
                ->wide();
        }

        $breakdowns[] = ReportBreakdown::make('division', __('Division wise sales'))
            ->columns([
                ReportColumn::text('name', __('Division')),
                ReportColumn::number('orders', __('Orders'))->sum(),
                ReportColumn::number('units', __('Units'))->sum(),
                ReportColumn::money('amount', __('Sales'))->sum(),
                ReportColumn::percent('share', __('Share')),
                ReportColumn::number('returned', __('Returned units'))->sum(),
                ...$profit(),
            ])
            ->rows($this->divisions($lines))
            ->hint(__('The division is read from the delivery address of each order. An address that names no district or known area is listed separately.'))
            ->bar('amount');

        $breakdowns[] = ReportBreakdown::make('source', __('Sales by channel'))
            ->columns([
                ReportColumn::text('name', __('Channel')),
                ReportColumn::number('orders', __('Orders'))->sum(),
                ReportColumn::number('units', __('Units'))->sum(),
                ReportColumn::money('amount', __('Sales'))->sum(),
                ...$profit(),
            ])
            ->rows($this->channels($lines))
            ->bar('amount');

        $purchases = ProductHistory::purchases($product->getKey(), $filters->from, $filters->to);

        if ($purchases !== null) {
            $breakdowns[] = $purchases;
        }

        return [...$breakdowns, ...(new ProductStockCheck($product))->breakdowns()];
    }

    public function columns(ReportFilters $filters): array
    {
        $product = $this->product($filters);
        // Returned units add up only where the returned orders are in the list; a total of the sales list
        // would leave them out and disagree with the card.
        $returned = ReportColumn::number('returned', __('Returned units'));

        if (in_array($filters->view, ['returned', 'all'], true)) {
            $returned->sum();
        }

        // Who bought, how much and what it made come first; the rest follows.
        $columns = [
            ReportColumn::date('date', __('Date')),
            ReportColumn::text('invoice', __('Invoice'))->copyable(),
            ReportColumn::text('customer', __('Customer')),
            ReportColumn::text('phone', __('Phone'))->copyable(),
            ReportColumn::number('quantity', __('Qty'))->sum(),
            ReportColumn::money('unit_price', __('Unit price')),
            ReportColumn::money('amount', __('Amount'))->sum(),
        ];

        if (User::currentCanSeeCostPrice()) {
            $columns[] = ReportColumn::money('cost', __('Product cost'))->sum();
            $columns[] = ReportColumn::money('profit', __('Profit'))->sum()->signed();
        }

        $columns[] = ReportColumn::badge('status', __('Status'))->colors([
            Order::STATUS_DRAFT => 'gray',
            Order::STATUS_CONFIRMED => 'info',
            Order::STATUS_PROCESSING => 'warning',
            Order::STATUS_COMPLETED => 'success',
            Order::STATUS_CANCELLED => 'danger',
            Order::STATUS_RETURNED => 'danger',
            Order::STATUS_REFUNDED => 'danger',
        ]);

        if ($product !== null && $this->hasVariants($product, $this->lines($filters))) {
            $columns[] = ReportColumn::text('variant', __('Variant'));
        }

        array_push(
            $columns,
            $returned,
            ReportColumn::text('district', __('District')),
            ReportColumn::text('reseller', __('Reseller')),
        );

        return $columns;
    }

    public function rows(ReportFilters $filters): iterable
    {
        $product = $this->product($filters);

        if ($product === null) {
            return [];
        }

        $canSeeCost = User::currentCanSeeCostPrice();
        $variants = $this->variants($product)->keyBy('id');

        return collect($this->lines($filters))
            ->filter(fn (array $line): bool => match ($filters->view) {
                'delivered' => $line['order']['bucket'] === SalesFigures::DELIVERED,
                'pending' => SalesFigures::isPending($line['order']['bucket']),
                'returned' => $line['order']['bucket'] === SalesFigures::RETURNED || $line['returned'] > 0,
                'all' => true,
                default => $line['order']['accounted'],
            })
            ->map(function (array $line) use ($canSeeCost, $variants): array {
                $order = $line['order'];
                // Cost and profit only on a line that counts as a sale, so the column totals equal the cards.
                $priced = $canSeeCost && $order['accounted'];
                $variant = $line['variant_id'] === null ? null : $variants->get($line['variant_id']);

                return [
                    'date' => $order['date'],
                    'invoice' => $order['number'],
                    'customer' => $order['customer'],
                    'phone' => $order['phone'],
                    'district' => $order['district'] === null ? null : __($order['district']),
                    'reseller' => $order['reseller'],
                    'variant' => $variant?->label() ?: $line['variant_label'],
                    'quantity' => $line['quantity'],
                    'returned' => $line['returned'],
                    'unit_price' => $line['unit_price'],
                    'amount' => $line['amount'],
                    'cost' => $priced ? $line['cost'] : null,
                    'profit' => $priced ? round($line['amount'] - $line['cost'], 2) : null,
                    'status' => $order['status'],
                ];
            })
            ->values();
    }

    public function screenSort(): ?array
    {
        return ['date', 'desc'];
    }

    /**
     * The customers who bought it, biggest first.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function buyers(array $lines): array
    {
        return collect($lines)
            ->filter(fn (array $line): bool => $line['order']['accounted'])
            ->groupBy(fn (array $line): int => $line['order']['customer_id'] ?? 0)
            ->map(function (Collection $set): array {
                $order = $set->first()['order'];
                $sum = ProductFigures::sum($set);

                return [
                    'name' => $order['customer'] ?? __('No customer'),
                    'phone' => $order['phone'],
                    'reseller' => $set->pluck('order.reseller')->filter()->unique()->implode(', ') ?: null,
                    'orders' => $sum['orders'],
                    'units' => $sum['units'],
                    'amount' => $sum['amount'],
                    'last_order' => $set->max(fn (array $line): string => $line['order']['date']),
                    'profit' => $sum['profit'],
                ];
            })
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * Every variation of the product, also one that sold nothing, plus the lines that name none.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function variantRows(Product $product, array $lines): array
    {
        $variants = $this->variants($product)->keyBy('id');
        $groups = collect($lines)->groupBy(fn (array $line): int => $line['variant_id'] ?? 0);

        return $variants->keys()
            ->merge($groups->keys())
            ->unique()
            ->map(function (int $id) use ($variants, $groups): array {
                $set = $groups->get($id, collect());
                $variant = $variants->get($id);
                $sum = ProductFigures::sum($set);
                $label = $variant?->label() ?: ($set->first()['variant_label'] ?? null);

                return [
                    'name' => $label ?: __('No variation recorded'),
                    'units' => $sum['units'],
                    'returned' => $sum['returned'],
                    'amount' => $sum['amount'],
                    'cost' => $sum['cost'],
                    'profit' => $sum['profit'],
                    'stock' => $variant?->stock,
                ];
            })
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function divisions(array $lines): array
    {
        return $this->grouped(
            $lines,
            fn (array $order): string => $order['division'] ?? SalesFigures::UNKNOWN_REGION,
            fn (string $division): string => $division === SalesFigures::UNKNOWN_REGION ? __('Address not recognised') : __($division),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function channels(array $lines): array
    {
        return $this->grouped(
            $lines,
            fn (array $order): string => $order['source'] !== '' ? $order['source'] : Order::SOURCE_ADMIN,
            fn (string $source): string => __(Order::SOURCES[$source] ?? (string) str($source)->headline()),
        );
    }

    /**
     * Lines grouped by something of their order, biggest sales first.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  callable(array<string, mixed>): string  $keyBy
     * @param  callable(string): string  $label
     * @return array<int, array<string, mixed>>
     */
    private function grouped(array $lines, callable $keyBy, callable $label): array
    {
        $total = ProductFigures::sum($lines)['amount'];

        return collect($lines)
            ->groupBy(fn (array $line): string => $keyBy($line['order']))
            ->map(function (Collection $set, string|int $key) use ($label, $total): array {
                $sum = ProductFigures::sum($set);

                return [
                    'name' => $label((string) $key),
                    'orders' => $sum['orders'],
                    'units' => $sum['units'],
                    'amount' => $sum['amount'],
                    'share' => $total > 0 ? round($sum['amount'] / $total * 100, 1) : 0.0,
                    'returned' => $sum['returned'],
                    'profit' => $sum['profit'],
                ];
            })
            ->filter(fn (array $row): bool => $row['orders'] > 0 || $row['returned'] > 0)
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function hasVariants(Product $product, array $lines): bool
    {
        return $product->has_variants || collect($lines)->contains(fn (array $line): bool => $line['variant_id'] !== null);
    }

    /** @return EloquentCollection<int, ProductVariant> */
    private function variants(Product $product): EloquentCollection
    {
        return $product->variants->each->setRelation('product', $product);
    }

    /** The stock on hand now at cost; a product with variations is valued variation by variation. */
    private function stockValue(Product $product): float
    {
        if (! $product->has_variants) {
            return (int) $product->stock * (float) $product->cost_price;
        }

        return (float) $this->variants($product)->where('is_active', true)->sum(fn (ProductVariant $variant): float => (int) $variant->stock * $variant->effectiveCostPrice());
    }

    /** @return array<int, array<string, mixed>> */
    private function lines(ReportFilters $filters): array
    {
        return $filters->productId === null ? [] : $this->figures($filters)->lines($filters->productId);
    }

    private function figures(ReportFilters $filters): ProductFigures
    {
        return $this->figures[$filters->from->toDateString().'|'.$filters->to->toDateString()] ??= new ProductFigures($filters->from, $filters->to);
    }

    private function product(ReportFilters $filters): ?Product
    {
        if ($filters->productId === null) {
            return null;
        }

        if (! array_key_exists($filters->productId, $this->products)) {
            $this->products[$filters->productId] = Product::query()->withTrashed()->find($filters->productId);
        }

        return $this->products[$filters->productId];
    }
}
