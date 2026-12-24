<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Reports as ReportsCluster;
use App\Models\Product;
use App\Models\Supplier;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportFormatter;
use App\Reports\ReportLayout;
use App\Reports\ReportMetric;
use App\Reports\ReportRegistry;
use App\Services\ReportExportService;
use App\Support\InfoTip;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * Every report on one screen: pick a report, pick a period, see the figures, the charts, the grouped
 * tables and the full list, and take it away as PDF, Excel, print or CSV. What each report holds lives
 * in App\Reports\Definitions; this page only draws it.
 */
class Reports extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $cluster = ReportsCluster::class;

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Reports';

    protected string $view = 'filament.pages.reports';

    private const GROUP_ICONS = [
        ReportDefinition::GROUP_OVERVIEW => 'heroicon-o-squares-2x2',
        ReportDefinition::GROUP_SALES => 'heroicon-o-shopping-bag',
        ReportDefinition::GROUP_PURCHASING => 'heroicon-o-truck',
        ReportDefinition::GROUP_INVENTORY => 'heroicon-o-archive-box',
        ReportDefinition::GROUP_ACCOUNTS => 'heroicon-o-banknotes',
        ReportDefinition::GROUP_SUPPLIERS => 'heroicon-o-building-storefront',
    ];

    #[Locked]
    public string $dateFrom = '';

    #[Locked]
    public string $dateTo = '';

    #[Locked]
    public string $reportType = 'sales';

    #[Locked]
    public ?int $supplierId = null;

    #[Locked]
    public ?int $productId = null;

    /** The chosen view of the detail list (ReportDefinition::views()). "view" itself is the Blade view. */
    #[Locked]
    public ?string $reportView = null;

    /** @var array<string, mixed>|null */
    public ?array $filterData = [];

    /** @var array<int, array<string, mixed>>|null rows of the active report, built once per request */
    private ?array $rowsCache = null;

    private ?ReportDefinition $definitionCache = null;

    private ?ReportFilters $filtersCache = null;

    /** @var array<int, ReportMetric>|null */
    private ?array $metricsCache = null;

    /** @var array<int, ReportBreakdown>|null */
    private ?array $breakdownsCache = null;

    public static function canAccess(): bool
    {
        return Auth::user()?->canAccessReports() ?? false;
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-reports-page'];
    }

    public function getTitle(): string|Htmlable
    {
        return __('Reports');
    }

    public function getHeading(): string|Htmlable
    {
        $definition = $this->definition();

        return InfoTip::heading($definition->title(), implode(' ', array_filter([
            $definition->description(),
            $definition->usesDateRange() || $definition->usesAsOfDate() ? null : __('This report shows the current figures, so it has no date range.'),
        ])));
    }

    public function getSubheading(): string|Htmlable|null
    {
        $filters = $this->filters();

        return implode(' — ', array_filter([
            $this->definition()->subject($filters),
            $this->definition()->periodLabel($filters),
        ])) ?: null;
    }

    /** The reports are listed on the page itself (two rows of tabs), with the supplier report among them. */
    public function getSubNavigation(): array
    {
        return [];
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->reportType = (string) request('report_type', 'sales');

        if (! ReportRegistry::find($this->reportType)?->canAccess()) {
            $this->reportType = 'sales';
        }

        $today = LocalTime::today();
        $this->supplierId = request()->integer('supplier_id') ?: null;
        $this->productId = request()->integer('product_id') ?: null;
        $this->reportView = ((string) request('view', '')) ?: null;
        $this->dateFrom = (string) request('date_from', $today);
        $this->dateTo = (string) request('date_to', $today);

        // What the filters made of them: a bad or reversed range never reaches a link or a picker.
        $filters = $this->filters();
        $this->dateFrom = $filters->from->toDateString();
        $this->dateTo = $filters->to->toDateString();
        $this->reportView = $filters->view;

        $this->filterForm->fill([
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'supplier_id' => $this->supplierId,
            'product_id' => $this->productId,
        ]);
    }

    public function filterForm(Schema $schema): Schema
    {
        $dated = fn (): bool => $this->definition()->usesDateRange() || $this->definition()->usesAsOfDate();

        return $schema
            ->components([
                Grid::make(['default' => 2, 'lg' => 4])
                    ->schema([
                        DatePicker::make('date_from')
                            ->label(__('From'))
                            ->closeOnDateSelection()
                            ->visible(fn (): bool => $this->definition()->usesDateRange() && ! $this->definition()->usesAsOfDate()),
                        DatePicker::make('date_to')
                            ->label(fn (): string => $this->definition()->usesAsOfDate() ? __('As of') : __('To'))
                            ->closeOnDateSelection()
                            ->visible($dated),
                        Select::make('supplier_id')
                            ->label(__('Supplier'))
                            ->placeholder(__('All suppliers'))
                            ->options(fn (): array => $this->supplierOptions())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn () => $this->applyFilters())
                            ->visible(fn (): bool => $this->definition()->usesSupplier()),
                        Select::make('product_id')
                            ->label(__('Product'))
                            ->placeholder(__('Search by name or SKU'))
                            ->searchable()
                            ->options(fn (): array => $this->productOptions())
                            ->getSearchResultsUsing(fn (string $search): array => $this->productOptions($search))
                            ->getOptionLabelUsing(fn (mixed $value): ?string => $this->productLabel((int) $value))
                            ->live()
                            ->afterStateUpdated(fn () => $this->applyFilters())
                            ->visible(fn (): bool => $this->definition()->usesProduct())
                            ->columnSpan(2),
                        Actions::make([
                            Action::make('applyDates')
                                ->label(__('Apply Filters'))
                                ->icon(Heroicon::Funnel)
                                ->action(fn () => $this->applyFilters()),
                        ])
                            ->verticallyAlignEnd()
                            ->visible($dated),
                    ]),
            ])
            ->statePath('filterData');
    }

    public function applyFilters(): void
    {
        $data = $this->filterForm->getState();

        $this->redirect(static::getUrl($this->urlParameters([
            'date_from' => $data['date_from'] ?? $this->dateFrom,
            'date_to' => $data['date_to'] ?? $this->dateTo,
            'supplier_id' => $this->definition()->usesSupplier() ? ($data['supplier_id'] ?? null) : null,
            'product_id' => $this->definition()->usesProduct() ? ($data['product_id'] ?? null) : null,
            'view' => null,
        ])));
    }

    protected function getHeaderActions(): array
    {
        $canExport = fn (): bool => (bool) Auth::user()?->canExportReports() && $this->notice() === null;

        return [
            Action::make('exportPdf')
                ->label(__('PDF'))
                ->icon(Heroicon::DocumentArrowDown)
                ->visible($canExport)
                ->url(fn (): string => $this->exportUrl('pdf')),
            Action::make('exportXlsx')
                ->label(__('Excel'))
                ->icon(Heroicon::TableCells)
                ->color('gray')
                ->visible($canExport)
                ->url(fn (): string => $this->exportUrl('xlsx')),
            Action::make('exportPrint')
                ->label(__('Print'))
                ->icon(Heroicon::Printer)
                ->color('gray')
                ->visible($canExport)
                ->url(fn (): string => $this->exportUrl('print'), shouldOpenInNewTab: true),
            Action::make('exportCsv')
                ->label(__('CSV'))
                ->icon(Heroicon::ArrowDownTray)
                ->color('gray')
                ->visible($canExport)
                ->url(fn (): string => $this->exportUrl('csv')),
        ];
    }

    public function definition(): ReportDefinition
    {
        // One instance per request, so a report that builds something heavy (the sales figures, a
        // supplier statement) builds it once.
        return $this->definitionCache ??= ReportRegistry::find($this->reportType) ?? ReportRegistry::find('sales');
    }

    public function filters(): ReportFilters
    {
        return $this->filtersCache ??= ReportFilters::forReport(
            $this->definition(),
            $this->dateFrom,
            $this->dateTo,
            $this->supplierId,
            $this->productId,
            $this->reportView,
        );
    }

    public function notice(): ?string
    {
        return $this->definition()->notice($this->filters());
    }

    /**
     * The groups of reports, with the screens that have a page of their own beside the reports they belong to.
     *
     * @return array<string, array{icon: string, items: array<int, array{key: string, label: string, icon: string, url: string, active: bool}>}>
     */
    public function navigationGroups(): array
    {
        $groups = [];

        foreach (ReportRegistry::groups() as $group => $keys) {
            foreach ($keys as $key) {
                $report = ReportRegistry::find($key);
                $groups[$group]['items'][] = [
                    'key' => $key,
                    'label' => $report->title(),
                    'icon' => $report->icon(),
                    'url' => $this->reportUrl($key),
                    'active' => $key === $this->reportType,
                ];
            }
        }

        if (SupplierReport::canAccess()) {
            $groups[ReportDefinition::GROUP_SUPPLIERS]['items'][] = [
                'key' => 'supplier-report',
                'label' => SupplierReport::getNavigationLabel(),
                'icon' => 'heroicon-o-building-storefront',
                'url' => SupplierReport::getUrl(),
                'active' => false,
            ];
        }

        if (ResellerSalesReport::canAccess()) {
            $groups[ReportDefinition::GROUP_SALES]['items'][] = [
                'key' => 'reseller-sales',
                'label' => ResellerSalesReport::getNavigationLabel(),
                'icon' => 'heroicon-o-user-group',
                'url' => ResellerSalesReport::getUrl(),
                'active' => false,
            ];
        }

        foreach ($groups as $group => $data) {
            $groups[$group]['icon'] = self::GROUP_ICONS[$group] ?? 'heroicon-o-document-text';
        }

        return $groups;
    }

    public function activeGroup(): string
    {
        return $this->definition()->group();
    }

    /** @return array<int, ReportMetric> */
    public function metrics(): array
    {
        return $this->metricsCache ??= $this->notice() === null ? $this->definition()->metrics($this->filters()) : [];
    }

    public function leadMetric(): ?ReportMetric
    {
        return collect($this->metrics())->first(fn (ReportMetric $metric): bool => $metric->lead);
    }

    public function kpisSchema(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 2, 'md' => 3, 'xl' => 4])
                ->schema(collect($this->metrics())
                    ->reject(fn (ReportMetric $metric): bool => $metric->lead)
                    ->map(fn (ReportMetric $metric): Stat => $this->stat($metric))
                    ->values()
                    ->all()),
        ]);
    }

    private function stat(ReportMetric $metric): Stat
    {
        $stat = Stat::make(
            $metric->hint === null ? $metric->label : InfoTip::heading($metric->label, $metric->hint),
            $metric->formatted(true),
        )
            ->icon($metric->icon)
            ->url($metric->url);

        if (filled($line = $metric->subLine(true))) {
            $stat->description($line) // info-tip:keep (a figure under the card, not an instruction)
                ->descriptionColor($metric->tone);
        }

        return $stat;
    }

    /** @return array<int, ReportChart> */
    public function charts(): array
    {
        if ($this->notice() !== null) {
            return [];
        }

        return array_values(array_filter($this->definition()->charts($this->filters()), fn (ReportChart $chart): bool => ! $chart->isEmpty()));
    }

    /** Charts are Livewire components of their own: the key changes with the filters so they redraw. */
    public function chartKey(ReportChart $chart): string
    {
        return 'report-chart-'.$chart->key.'-'.md5($this->reportType.'|'.$this->filters()->key());
    }

    /** @return array<int, ReportBreakdown> */
    public function breakdowns(): array
    {
        return $this->breakdownsCache ??= $this->notice() === null
            ? array_values(array_filter($this->definition()->breakdowns($this->filters()), fn (ReportBreakdown $breakdown): bool => ! $breakdown->isEmpty()))
            : [];
    }

    public function breakdownsSchema(Schema $schema): Schema
    {
        $breakdowns = $this->breakdowns();
        $full = ReportLayout::fullRows($breakdowns);

        // Two tables share a row only where each still has Filament's 36rem for its header row, sidebar open or not.
        return $schema->components([
            Grid::make(['default' => 1, '@7xl' => 2])
                ->gridContainer()
                ->schema(array_map(
                    fn (ReportBreakdown $breakdown, bool $fullRow): Section => $this->breakdownSection($breakdown, $fullRow),
                    $breakdowns,
                    $full,
                )),
        ]);
    }

    private function breakdownSection(ReportBreakdown $breakdown, bool $fullRow): Section
    {
        $columns = array_values(array_filter($breakdown->columns, fn (ReportColumn $column): bool => $column->onScreen));

        return Section::make($breakdown->title)
            ->infoTip($breakdown->hint)
            ->collapsible()
            ->collapsed($breakdown->collapsed)
            ->columnSpan($fullRow ? ['default' => 1, '@7xl' => 2] : 1)
            ->schema([
                RepeatableEntry::make('breakdown_'.$breakdown->key)
                    ->hiddenLabel()
                    ->state($this->breakdownRows($breakdown, $columns))
                    ->table(array_map(
                        fn (ReportColumn $column): TableColumn => TableColumn::make($column->label)
                            ->alignment($column->isNumeric() ? Alignment::End : Alignment::Start),
                        $columns,
                    ))
                    ->schema(array_map(fn (ReportColumn $column): TextEntry => $this->breakdownEntry($column), $columns)),
            ]);
    }

    /**
     * @param  array<int, ReportColumn>  $columns
     * @return array<int, array<string, mixed>> the cells already written as a person reads them
     */
    private function breakdownRows(ReportBreakdown $breakdown, array $columns): array
    {
        $filters = $this->filters();
        $rows = [];

        foreach ($breakdown->rows as $row) {
            $item = [];

            foreach ($columns as $column) {
                $value = $row[$column->key] ?? null;
                $item[$column->key] = ReportFormatter::screen($column, $value, true);

                if ($column->link !== null) {
                    $item['_url_'.$column->key] = ($column->link)($row, $filters);
                }

                if ($column->signed) {
                    $item['_tone_'.$column->key] = self::signedColor($value);
                }
            }

            $rows[] = $item;
        }

        if (count($rows) > 1 && collect($columns)->contains(fn (ReportColumn $column): bool => $column->summed)) {
            $total = ['_total' => true];

            foreach ($columns as $index => $column) {
                $sum = collect($breakdown->rows)->sum(fn (array $row): float => (float) ($row[$column->key] ?? 0));
                $total[$column->key] = $column->summed
                    ? ReportFormatter::screen($column, $sum, true)
                    : ($index === 0 ? __('Total') : '');

                if ($column->signed && $column->summed) {
                    $total['_tone_'.$column->key] = self::signedColor($sum);
                }
            }

            $rows[] = $total;
        }

        return $rows;
    }

    private function breakdownEntry(ReportColumn $column): TextEntry
    {
        $item = fn (TextEntry $component, string $key): mixed => data_get($component->getContainer()->getConstantState(), $key);

        // Filament hides the label while the table has its header row, and shows it where a phone stacks the cells.
        $entry = TextEntry::make($column->key)
            ->label($column->label)
            ->placeholder('—')
            ->weight(fn (TextEntry $component): ?FontWeight => $item($component, '_total') ? FontWeight::Bold : null);

        if ($column->isNumeric()) {
            $entry->alignEnd();
        }

        if ($column->link !== null) {
            $entry->url(fn (TextEntry $component): ?string => $item($component, '_url_'.$column->key))->color('primary');
        }

        if ($column->signed) {
            $entry->color(fn (TextEntry $component): ?string => $item($component, '_tone_'.$column->key));
        }

        if ($column->copyable) {
            $entry->copyable();
        }

        return $entry;
    }

    /** @return array<int, array{label: string, value: float, strong: bool, note: ?string}> */
    public function summaryLines(): array
    {
        return $this->definition()->summary($this->filters());
    }

    public function summaryTitle(): string
    {
        return $this->definition()->summaryTitle();
    }

    /** @return array<string, string> */
    public function supplierOptions(): array
    {
        return Supplier::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> product id => "name (SKU)" */
    public function productOptions(string $search = ''): array
    {
        return Product::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")))
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Product $product): array => [$product->getKey() => $this->productName($product)])
            ->all();
    }

    private function productLabel(int $id): ?string
    {
        $product = Product::withTrashed()->find($id);

        return $product ? $this->productName($product) : null;
    }

    private function productName(Product $product): string
    {
        return filled($product->sku) ? "{$product->name} ({$product->sku})" : (string) $product->name;
    }

    public function presetUrl(string $from, string $to): string
    {
        return static::getUrl($this->urlParameters(['date_from' => $from, 'date_to' => $to]));
    }

    public function viewUrl(?string $view): string
    {
        return static::getUrl($this->urlParameters(['view' => $view]));
    }

    /** Another report for the same period; what only this report understands is left behind. */
    public function reportUrl(string $type): string
    {
        $target = ReportRegistry::find($type);

        return static::getUrl($this->urlParameters([
            'report_type' => $type,
            'supplier_id' => $target?->usesSupplier() ? $this->supplierId : null,
            'product_id' => $target?->usesProduct() ? $this->productId : null,
            'view' => null,
        ]));
    }

    public function activeReportCount(): int
    {
        return count($this->rows());
    }

    /**
     * Sums of the columns marked ->sum(), already formatted.
     *
     * @return array<string, string> label => total
     */
    public function totals(): array
    {
        return app(ReportExportService::class)->totals(collect($this->screenColumns()), $this->rows(), onScreen: true);
    }

    public function exportUrl(string $format): string
    {
        $route = match ($format) {
            'xlsx' => 'reports.export.xlsx',
            'pdf' => 'reports.export.pdf',
            'print' => 'reports.print',
            default => 'reports.export',
        };

        return route($route, array_filter([
            'type' => $this->reportType,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'supplier_id' => $this->supplierId,
            'product_id' => $this->productId,
            'view' => $this->reportView,
            'print' => $format === 'print' ? 1 : null,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    public function money(float|int|string|null $amount): string
    {
        return MoneyFormatter::screenCurrency($amount);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Full list'))
            ->records(fn (?string $search, ?string $sortColumn, ?string $sortDirection, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $this->tableRecords($search, $sortColumn, $sortDirection, (int) $page, $recordsPerPage))
            ->columns($this->tableColumns())
            ->searchable()
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading($this->definition()->emptyHeading())
            ->emptyStateDescription(__('Try a different report type or date range.'))
            ->emptyStateIcon($this->definition()->icon())
            ->striped();
    }

    /** @return array<ReportColumn> */
    private function screenColumns(): array
    {
        return collect($this->definition()->columns($this->filters()))
            ->filter(fn (ReportColumn $column): bool => $column->onScreen)
            ->values()
            ->all();
    }

    /** Green for a gain, red for a loss; nothing for zero or no figure. */
    private static function signedColor(mixed $value): ?string
    {
        return match (true) {
            ! is_numeric($value) || round((float) $value, 2) === 0.0 => null,
            (float) $value < 0 => 'danger',
            default => 'success',
        };
    }

    /** @return array<TextColumn> */
    private function tableColumns(): array
    {
        return collect($this->screenColumns())
            ->map(function (ReportColumn $report): TextColumn {
                $column = TextColumn::make($report->key)
                    ->label($report->label)
                    ->placeholder(__('Not set'))
                    ->sortable()
                    ->formatStateUsing(fn (mixed $state): string => ReportFormatter::screen($report, $state, true));

                if ($report->isNumeric()) {
                    $column->alignEnd();
                }

                if ($report->wrap) {
                    $column->wrap();
                }

                if ($report->copyable) {
                    $column->copyable();
                }

                if ($report->link) {
                    $column->url(fn (array $record): ?string => ($report->link)($record, $this->filters()));
                }

                if ($report->signed) {
                    $column->color(fn (mixed $state): ?string => self::signedColor($state));
                }

                if ($report->type === ReportColumn::BADGE) {
                    $column->badge()->color(fn (mixed $state): string => $report->colors[(string) $state] ?? $report->badgeColor);
                }

                return $column;
            })
            ->all();
    }

    private function tableRecords(?string $search, ?string $sortColumn, ?string $sortDirection, int $page, int|string $perPage): LengthAwarePaginator
    {
        $rows = collect($this->rows());

        if (filled($search)) {
            $needle = mb_strtolower(trim($search));
            $columns = $this->screenColumns();

            $rows = $rows->filter(function (array $row) use ($needle, $columns): bool {
                foreach ($columns as $column) {
                    if (str_contains(mb_strtolower(ReportFormatter::screen($column, $row[$column->key] ?? null)), $needle)) {
                        return true;
                    }
                }

                return false;
            });
        }

        // Only a shown column can be sorted on: a hidden one (cost, profit) would rank the rows by it.
        if (filled($sortColumn) && collect($this->screenColumns())->contains(fn (ReportColumn $column): bool => $column->key === $sortColumn)) {
            $rows = $sortDirection === 'desc' ? $rows->sortByDesc($sortColumn) : $rows->sortBy($sortColumn);
        }

        $total = $rows->count();
        $perPage = $perPage === 'all' ? max(1, $total) : (int) $perPage;

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)
                ->mapWithKeys(fn (array $row, int $index): array => ["row-{$index}" => $row])
                ->all(),
            $total,
            $perPage,
            $page,
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(): array
    {
        if ($this->rowsCache !== null) {
            return $this->rowsCache;
        }

        if ($this->notice() !== null) {
            return $this->rowsCache = [];
        }

        $definition = $this->definition();
        $rows = collect($definition->rows($this->filters()))->values();

        if ($sort = $definition->screenSort()) {
            $rows = ($sort[1] === 'desc' ? $rows->sortByDesc($sort[0]) : $rows->sortBy($sort[0]))->values();
        }

        return $this->rowsCache = $rows->all();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function urlParameters(array $overrides): array
    {
        return array_filter([
            'report_type' => $this->reportType,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'supplier_id' => $this->supplierId,
            'product_id' => $this->productId,
            'view' => $this->reportView,
            ...$overrides,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
