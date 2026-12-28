<?php

namespace App\Reports\Definitions;

use App\Filament\Resources\Purchases\PurchaseResource;
use App\Models\Purchase;
use App\Models\User;
use App\Reports\Figures\PurchaseFigures;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportLinks;
use App\Reports\ReportMetric;
use Carbon\Carbon;

/**
 * What was bought in the period, what is coming right now (bought and not received, whatever its date) and
 * what each purchase is worth: value, expected sale value, expected profit, paid and due.
 */
class PurchasesReport extends ReportDefinition
{
    /** @var array<string, PurchaseFigures> */
    private array $figures = [];

    public function key(): string
    {
        return 'purchases';
    }

    public function title(): string
    {
        return __('Purchase Report');
    }

    public function description(): string
    {
        return __('What was bought, what is coming and what each purchase is worth.');
    }

    public function group(): string
    {
        return self::GROUP_PURCHASING;
    }

    public function icon(): string
    {
        return 'heroicon-o-truck';
    }

    public function filename(): string
    {
        return 'purchase-report';
    }

    public function emptyHeading(): string
    {
        return __('No purchases found');
    }

    public function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Purchase::class) ?? false;
    }

    public function views(): array
    {
        return [
            'open' => __('Not received yet'),
            'received' => __('Received'),
            'on_way' => __('On the way'),
            'pending' => __('Pending in China'),
            'draft' => __('Draft'),
            'cancelled' => __('Cancelled'),
        ];
    }

    public function metrics(ReportFilters $filters): array
    {
        $figures = $this->figures($filters);
        $listed = PurchaseFigures::totals($figures->listed());
        $received = PurchaseFigures::totals($figures->view('received'));
        $inChina = PurchaseFigures::totals($figures->open(PurchaseFigures::STAGE_IN_CHINA));
        $onTheWay = PurchaseFigures::totals($figures->open(PurchaseFigures::STAGE_ON_THE_WAY));
        $bought = PurchaseFigures::totals($figures->bought());

        $comingCard = fn (string $label, array $totals, string $key, string $view): ReportMetric => ReportMetric::money($key, $label, $totals['cost'])
            ->sub(':count purchases · expected sales :amount', ['count' => $totals['count'], 'amount' => ['money', $totals['sale']]])
            ->url(ReportLinks::report('purchases', $filters, ['view' => $view]));

        $metrics = [
            ReportMetric::money('purchases', __('Purchases in period'), $listed['cost'])
                ->icon('heroicon-o-shopping-cart')
                ->tone('primary')
                ->lead()
                ->sub(':count purchases · :pieces pieces', ['count' => $listed['count'], 'pieces' => $listed['pieces']])
                ->hint(__('Total of the purchases dated in the chosen period, with their import costs. Drafts are included, cancelled purchases are not.')),

            ReportMetric::money('received', __('Received'), $received['cost'])
                ->icon('heroicon-o-check-circle')
                ->tone('success')
                ->sub(':count purchases', ['count' => $received['count']])
                ->hint(__('Purchases dated in the chosen period whose goods are now in stock.'))
                ->url(ReportLinks::report('purchases', $filters, ['view' => 'received'])),

            $comingCard(__('Pending in China now'), $inChina, 'in_china', 'pending')
                ->icon('heroicon-o-clock')
                ->tone('warning')
                ->hint(__('Bought in China and not shipped yet, whatever the purchase date.')),

            $comingCard(__('On the way now'), $onTheWay, 'on_the_way', 'on_way')
                ->icon('heroicon-o-truck')
                ->tone('info')
                ->hint(__('Shipped or in Bangladesh but not in stock yet, whatever the purchase date.')),
        ];

        $expected = ReportMetric::money('expected_sales', __('Expected sales value'), $bought['sale'])
            ->icon('heroicon-o-tag')
            ->tone('primary')
            ->hint(__('Sellable pieces of the received and still coming purchases of the period, at today\'s selling price. Drafts and cancelled purchases are not counted.'));

        if ($bought['unpriced'] > 0) {
            $expected->sub(':count products have no selling price', ['count' => $bought['unpriced']]);
        }

        $metrics[] = $expected;

        if (User::currentCanSeeCostPrice()) {
            $profit = $bought['profit'];

            $metric = ReportMetric::money('expected_profit', $profit >= 0 ? __('Expected profit') : __('Expected loss'), abs($profit))
                ->icon($profit >= 0 ? 'heroicon-o-arrow-trending-up' : 'heroicon-o-arrow-trending-down')
                ->tone($profit >= 0 ? 'success' : 'danger')
                ->hint(__('Expected sales value minus the total cost of the same purchases, before courier, ads and other selling expenses.'));

            if ($bought['unpriced'] > 0) {
                $metric->sub('Incomplete: :count products have no selling price', ['count' => $bought['unpriced']]);
            }

            $metrics[] = $metric;
        }

        $metrics[] = ReportMetric::money('paid', __('Paid'), $listed['paid'])
            ->icon('heroicon-o-banknotes')
            ->tone('success')
            ->hint(__('Paid amount written on the purchases of the period.'));

        $metrics[] = ReportMetric::money('due', __('Due'), $listed['due'])
            ->icon('heroicon-o-exclamation-circle')
            ->tone($listed['due'] > 0 ? 'danger' : 'gray')
            ->hint(__('Due amount written on the purchases of the period. Money paid through a supplier account does not change it: see the Supplier Due Report for what is owed.'))
            ->url(ReportLinks::report('supplier-dues', $filters));

        return $metrics;
    }

    public function charts(ReportFilters $filters): array
    {
        $figures = $this->figures($filters);
        $stages = $figures->byStage();
        $trend = $figures->trend();

        return [
            ReportChart::bar('stages', __('Value by stage'))
                ->labels(array_column($stages, 'name'))
                ->series(__('Cost value'), array_column($stages, 'cost'), ReportChart::COLOR_BLUE)
                ->series(__('Expected sales value'), array_map(fn (array $row): float => (float) ($row['sale'] ?? 0), $stages), ReportChart::COLOR_GREEN),

            ReportChart::bar('trend', $trend['step'] === 'month' ? __('Purchases by month') : __('Purchases by day'))
                ->labels(array_map(
                    fn (string $key): string => $trend['step'] === 'month' ? Carbon::parse($key.'-01')->format('M Y') : Carbon::parse($key)->format('d M'),
                    array_keys($trend['points']),
                ))
                ->series(__('Cost value'), array_values($trend['points']), ReportChart::COLOR_BLUE)
                ->overTime(),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        $figures = $this->figures($filters);
        $canSeeCost = User::currentCanSeeCostPrice();
        $profit = fn (): array => $canSeeCost ? [ReportColumn::money('profit', __('Expected profit'))->sum()->signed()] : [];

        $open = collect($figures->open())
            ->sortBy(fn (array $purchase): array => [
                $purchase['stage'] === PurchaseFigures::STAGE_ON_THE_WAY ? 0 : 1,
                $purchase['expected_arrival']?->getTimestamp() ?? PHP_INT_MAX,
            ])
            ->map(fn (array $purchase): array => [
                'id' => $purchase['id'],
                'purchase' => $purchase['number'],
                'supplier' => $purchase['supplier'],
                'stage' => $purchase['stage'],
                'status' => $this->statusLabel($purchase['status']),
                'tracking' => $purchase['tracking'],
                'expected_arrival' => $purchase['expected_arrival'],
                'cost' => $purchase['total'],
                'sale' => $purchase['sale_value'],
                'profit' => $canSeeCost ? $purchase['profit'] : null,
            ])
            ->values();

        $byStage = array_values(array_filter($figures->byStage(), fn (array $row): bool => $row['count'] > 0));

        return [
            ReportBreakdown::make('open', __('Open purchases now'))
                ->columns([
                    $this->purchaseColumn(),
                    ReportColumn::text('supplier', __('Supplier')),
                    $this->stageColumn(),
                    ReportColumn::text('status', __('Status')),
                    ReportColumn::text('tracking', __('Tracking'))->wrap(),
                    ReportColumn::date('expected_arrival', __('Expected arrival')),
                    ReportColumn::money('cost', __('Cost value'))->sum(),
                    ReportColumn::money('sale', __('Expected sales value'))->sum(),
                    ...$profit(),
                ])
                ->rows($open)
                ->hint(__('Every purchase that is bought and not received yet, whatever its date.'))
                ->wide(),

            ReportBreakdown::make('stages', __('Purchases by stage'))
                ->columns([
                    ReportColumn::text('name', __('Stage')),
                    ReportColumn::number('count', __('Purchases'))->sum(),
                    ReportColumn::number('pieces', __('Pieces'))->sum(),
                    ReportColumn::money('cost', __('Cost value'))->sum(),
                    ReportColumn::money('sale', __('Expected sales value'))->sum(),
                    ...$profit(),
                ])
                ->rows(array_map(
                    fn (array $row): array => [...$row, 'profit' => $canSeeCost ? $row['profit'] : null],
                    $byStage,
                ))
                ->hint(__('Purchases dated in the chosen period. Cancelled purchases are left out.'))
                ->bar('cost')
                ->wide(),

            ReportBreakdown::make('suppliers', __('By supplier'))
                ->columns([
                    ReportColumn::text('name', __('Supplier')),
                    ReportColumn::number('count', __('Purchases'))->sum(),
                    ReportColumn::number('pieces', __('Pieces'))->sum(),
                    ReportColumn::money('cost', __('Cost value'))->sum(),
                    ReportColumn::money('paid', __('Paid'))->sum(),
                    ReportColumn::money('due', __('Due'))->sum(),
                ])
                ->rows($figures->bySupplier())
                ->bar('cost'),

            ReportBreakdown::make('products', __('Top products bought'))
                ->columns([
                    ReportColumn::text('name', __('Product'))->wrap()->linkTo(
                        fn (array $row, ReportFilters $filters): ?string => ReportLinks::product($row['product_id'] ?? null, $filters),
                    ),
                    ReportColumn::number('quantity', __('Qty')),
                    // The goods' own price is the product cost price: shown only with the cost permission.
                    ...($canSeeCost ? [ReportColumn::money('cost', __('Buy value'))] : []),
                    ReportColumn::money('sale', __('Expected sales value')),
                ])
                ->rows(array_map(
                    fn (array $row): array => [...$row, 'cost' => $canSeeCost ? $row['cost'] : null],
                    $figures->topProducts(),
                ))
                ->hint(__('Received and still coming purchases of the period, most pieces first.'))
                ->bar('quantity'),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        // What the parcel is worth comes first, so it is seen without scrolling sideways.
        $columns = [
            ReportColumn::date('date', __('Date')),
            $this->purchaseColumn(),
            ReportColumn::text('supplier', __('Supplier')),
            $this->stageColumn(),
            ReportColumn::money('total', __('Total cost'))->sum(),
            ReportColumn::money('sale_value', __('Expected sales value'))->sum(),
        ];

        if (User::currentCanSeeCostPrice()) {
            $columns[] = ReportColumn::money('profit', __('Expected profit'))->sum()->signed();
        }

        array_push(
            $columns,
            ReportColumn::money('paid', __('Paid'))->sum(),
            ReportColumn::money('due', __('Due'))->sum(),
            ReportColumn::text('status', __('Status')),
            ReportColumn::number('pieces', __('Pieces'))->sum(),
            ReportColumn::text('warehouse', __('Warehouse')),
            ReportColumn::text('transport', __('Transport')),
            ReportColumn::text('tracking', __('Tracking'))->wrap(),
            ReportColumn::date('expected_arrival', __('Expected arrival')),
            ReportColumn::date('received_date', __('Received date')),
        );

        // One column per China-to-BD cost head: a spreadsheet detail, too wide for the screen.
        foreach (Purchase::CHINA_TO_BD_COST_FIELDS as $field => $label) {
            $columns[] = ReportColumn::money("cost_{$field}", __($label))->exportOnly();
        }

        $columns[] = ReportColumn::money('china_to_bd_costs', __('China to BD Costs'))->screenOnly();
        $columns[] = ReportColumn::money('china_to_bd_total', __('China to BD Cost Total'))->exportOnly();

        foreach ($this->customCostLabels($filters) as $index => $label) {
            $columns[] = ReportColumn::money("custom_cost_{$index}", $label);
        }

        $columns[] = ReportColumn::money('landed_total', __('Landed Cost Total'))->exportOnly();

        return $columns;
    }

    public function rows(ReportFilters $filters): iterable
    {
        $labels = $this->customCostLabels($filters);
        $canSeeCost = User::currentCanSeeCostPrice();

        return collect($this->figures($filters)->view($filters->view))
            ->map(function (array $purchase) use ($labels, $canSeeCost): array {
                $row = [
                    'id' => $purchase['id'],
                    'date' => $purchase['date'],
                    'purchase' => $purchase['number'],
                    'supplier' => $purchase['supplier'],
                    'warehouse' => $purchase['warehouse'],
                    'stage' => $purchase['stage'],
                    'status' => $this->statusLabel($purchase['status']),
                    'transport' => isset(Purchase::TRANSPORT_MODES[$purchase['transport_mode']])
                        ? __(Purchase::TRANSPORT_MODES[$purchase['transport_mode']])
                        : null,
                    'tracking' => $purchase['tracking'],
                    'expected_arrival' => $purchase['expected_arrival'],
                    'received_date' => $purchase['received_date'],
                    'pieces' => $purchase['pieces'],
                ];

                foreach ($purchase['costs'] as $field => $amount) {
                    $row["cost_{$field}"] = $amount;
                }

                $row['china_to_bd_costs'] = $purchase['china_to_bd'];
                $row['china_to_bd_total'] = $purchase['china_to_bd'];

                foreach ($labels as $index => $label) {
                    $row["custom_cost_{$index}"] = $purchase['custom_costs'][$label] ?? 0.0;
                }

                return [
                    ...$row,
                    'landed_total' => $purchase['landed_total'],
                    'total' => $purchase['total'],
                    'sale_value' => $purchase['sale_value'],
                    'profit' => $canSeeCost ? $purchase['profit'] : null,
                    'paid' => $purchase['paid'],
                    'due' => $purchase['due'],
                ];
            });
    }

    public function screenSort(): ?array
    {
        return ['date', 'desc'];
    }

    /** @return array<int, string> the custom cost names ("Warehouse Charge") used by the purchases shown */
    private function customCostLabels(ReportFilters $filters): array
    {
        return collect($this->figures($filters)->view($filters->view))
            ->flatMap(fn (array $purchase): array => array_keys($purchase['custom_costs']))
            ->unique()
            ->values()
            ->all();
    }

    private function purchaseColumn(): ReportColumn
    {
        return ReportColumn::text('purchase', __('Purchase'))
            ->copyable()
            ->linkTo(fn (array $row): ?string => isset($row['id']) ? PurchaseResource::getUrl('view', ['record' => $row['id']]) : null);
    }

    /** The stage in words with its colour: where the goods are, grouped. */
    private function stageColumn(): ReportColumn
    {
        return ReportColumn::badge('stage', __('Stage'))->colors([
            PurchaseFigures::STAGE_DRAFT => 'gray',
            PurchaseFigures::STAGE_IN_CHINA => 'warning',
            PurchaseFigures::STAGE_ON_THE_WAY => 'info',
            PurchaseFigures::STAGE_RECEIVED => 'success',
            PurchaseFigures::STAGE_CANCELLED => 'danger',
        ]);
    }

    /** The exact step of the import journey. */
    private function statusLabel(string $status): string
    {
        return __(Purchase::STATUSES[$status] ?? (string) str($status)->headline());
    }

    private function figures(ReportFilters $filters): PurchaseFigures
    {
        return $this->figures[$filters->from->toDateString().'|'.$filters->to->toDateString()] ??= new PurchaseFigures($filters->from, $filters->to);
    }
}
