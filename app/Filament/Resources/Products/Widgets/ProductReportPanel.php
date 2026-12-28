<?php

namespace App\Filament\Resources\Products\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Livewire\Reports\ReportChartWidget;
use App\Models\Product;
use App\Reports\DatePresets;
use App\Reports\Definitions\ProductReport;
use App\Reports\Figures\ProductHistory;
use App\Reports\ReportBreakdown;
use App\Reports\ReportChart;
use App\Reports\ReportFilters;
use App\Reports\ReportLayout;
use App\Reports\ReportMetric;
use App\Reports\ReportRegistry;
use App\Reports\ReportSections;
use App\Support\BanglaDigits;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * The product's report on its own page: the figures, the trend, the latest orders, the purchases it came in on
 * and who bought it, with the same PDF / Excel / CSV files as the Product report. Every figure is the Product
 * report's (ProductReport), so the page and the report cannot disagree.
 */
class ProductReportPanel extends Widget implements HasActions, HasSchemas
{
    use GuardsWidgetRendering;
    use InteractsWithActions;
    use InteractsWithSchemas;

    public const ALL_TIME = 'all';

    /** Customers listed by name on the page; the files have them all. */
    private const BUYERS_SHOWN = 15;

    /** Orders listed in a stock check table on the page; the PDF and Excel have them all. */
    private const CHECK_ROWS_SHOWN = 15;

    /**
     * The report's cards as this page shows them: money first, so profit is in the first row. Current stock and
     * its value are not repeated: the product's own cards right above show them.
     */
    private const CARDS = [
        'sales', 'profit', 'cost', 'margin',
        'units', 'orders', 'customers', 'average_price',
        'returned', 'pending', 'coming',
    ];

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.resources.products.widgets.product-report-panel';

    #[Locked]
    public int $productId = 0;

    /** ALL_TIME or a key of DatePresets. */
    #[Locked]
    public string $period = self::ALL_TIME;

    public function mount(Product $record): void
    {
        $this->productId = (int) $record->getKey();
    }

    public function setPeriod(string $period): void
    {
        $this->period = array_key_exists($period, DatePresets::all()) ? $period : self::ALL_TIME;
        $this->cachedSchemas = [];
    }

    public function reportSchema(Schema $schema): Schema
    {
        return $schema->components($this->sections());
    }

    /** @return array<int, Component> */
    private function sections(): array
    {
        $report = new ProductReport;
        $filters = $this->filters($report);
        $canReport = $this->canSeeReport($report);
        $sections = [];

        if ($canReport) {
            $sections[] = $this->summarySection($report, $filters);
            $charts = $this->chartsSection($report, $filters);

            if ($charts !== null) {
                $sections[] = $charts;
            }
        }

        $breakdowns = $canReport ? collect($report->breakdowns($filters)) : collect();
        $isStockCheck = fn (ReportBreakdown $breakdown): bool => str_starts_with($breakdown->key, 'stock_');

        foreach ($breakdowns->filter($isStockCheck) as $breakdown) {
            $sections[] = ReportSections::breakdown(
                $breakdown->top(self::CHECK_ROWS_SHOWN, fn (int $others): string => __('Other orders (:count)', ['count' => BanglaDigits::numberFormat($others)])),
                $filters,
            );
        }

        $orders = ProductHistory::latestOrders($this->productId);

        if ($orders !== null) {
            $sections[] = $this->listSection($orders, $filters, __('No orders with this product yet.'));
        }

        $purchases = ProductHistory::purchases($this->productId, $filters->from, $filters->to);

        if ($purchases !== null) {
            $sections[] = $this->listSection($purchases, $filters, __('No purchases of this product in this period.'));
        }

        if ($canReport) {
            $others = $breakdowns
                ->reject($isStockCheck)
                ->reject(fn (ReportBreakdown $breakdown): bool => $breakdown->key === 'purchases' || $breakdown->isEmpty())
                // Who bought it stays open; the rest is opened when wanted.
                ->map(fn (ReportBreakdown $breakdown): ReportBreakdown => $breakdown->key === 'buyers'
                    ? $breakdown->top(self::BUYERS_SHOWN, fn (int $others): string => __('Other customers (:count)', ['count' => BanglaDigits::numberFormat($others)]))
                    : $breakdown->collapsed())
                ->values();

            foreach ($others as $breakdown) {
                $sections[] = ReportSections::breakdown($breakdown, $filters);
            }
        }

        return $sections;
    }

    private function summarySection(ProductReport $report, ReportFilters $filters): Section
    {
        $periods = [self::ALL_TIME => __('All time'), ...array_map(fn (array $preset): string => $preset['label'], DatePresets::all())];
        $label = $this->period === self::ALL_TIME
            // Not describe(): a history that happens to be 30 days long is still "All time", not "Last 30 days".
            ? __('All time').' · '.DatePresets::dates($filters->from, $filters->to)
            : DatePresets::describe($filters->from, $filters->to);
        $canExport = (bool) Auth::user()?->canExportReports();

        return Section::make(__('Sales summary'))
            ->icon('heroicon-o-chart-bar')
            ->headerActions([
                Action::make('productPdf')
                    ->label(__('PDF'))
                    ->icon(Heroicon::DocumentArrowDown)
                    ->size('sm')
                    ->visible($canExport)
                    ->url($this->exportUrl('reports.export.pdf', $filters)),
                Action::make('productXlsx')
                    ->label(__('Excel'))
                    ->icon(Heroicon::TableCells)
                    ->color('gray')
                    ->size('sm')
                    ->visible($canExport)
                    ->url($this->exportUrl('reports.export.xlsx', $filters)),
                Action::make('productCsv')
                    ->label(__('CSV'))
                    ->icon(Heroicon::ArrowDownTray)
                    ->color('gray')
                    ->size('sm')
                    ->visible($canExport)
                    ->url($this->exportUrl('reports.export', $filters)),
            ])
            ->schema([
                Actions::make(array_map(
                    fn (string $key, string $text): Action => Action::make('period_'.str_replace('-', '_', $key))
                        ->label($text)
                        ->size('sm')
                        ->color($this->period === $key ? 'primary' : 'gray')
                        ->action(fn () => $this->setPeriod($key)),
                    array_keys($periods),
                    $periods,
                )),
                TextEntry::make('period_label')
                    ->hiddenLabel()
                    ->state($label)
                    ->badge()
                    ->color('gray')
                    ->icon('heroicon-o-calendar'),
                Grid::make(['default' => 2, 'md' => 3, 'xl' => 4])
                    ->extraAttributes(['class' => 'reports-kpis'])
                    ->schema(array_map(
                        fn (ReportMetric $metric): Stat => ReportSections::stat($metric->withoutSub()),
                        $this->cards($report, $filters),
                    )),
            ]);
    }

    /** @return array<int, ReportMetric> what this person may see of CARDS, in that order */
    private function cards(ProductReport $report, ReportFilters $filters): array
    {
        $metrics = collect($report->metrics($filters))->keyBy('key');

        return collect(self::CARDS)->map(fn (string $key): ?ReportMetric => $metrics->get($key))->filter()->values()->all();
    }

    /** Sales and pieces over the period, only where something was sold. */
    private function chartsSection(ProductReport $report, ReportFilters $filters): ?Section
    {
        $charts = array_values(array_filter(
            $report->charts($filters),
            fn (ReportChart $chart): bool => in_array($chart->key, ['sales_trend', 'units_trend'], true) && ! $chart->isEmpty(),
        ));

        if ($charts === []) {
            return null;
        }

        $full = ReportLayout::fullRows($charts);

        return Section::make(__('Sales over time'))
            ->icon('heroicon-o-presentation-chart-line')
            ->collapsible()
            ->schema([
                Grid::make(['default' => 1, 'lg' => 2])->schema(array_map(
                    fn (ReportChart $chart, bool $fullRow): Livewire => Livewire::make(ReportChartWidget::class, ['chart' => $chart->toArray()])
                        // A new key when the period changes, so the chart is drawn again.
                        ->key('product-'.$chart->key.'-'.md5($filters->key()))
                        ->columnSpan($fullRow ? ['default' => 1, 'lg' => 2] : 1),
                    $charts,
                    $full,
                )),
            ]);
    }

    /** A grouped table that stays on the page when it has nothing to show. */
    private function listSection(ReportBreakdown $breakdown, ReportFilters $filters, string $empty): Section
    {
        if (! $breakdown->isEmpty()) {
            return ReportSections::breakdown($breakdown, $filters);
        }

        return Section::make($breakdown->title)->schema([
            EmptyState::make($empty)->icon('heroicon-o-inbox')->contained(false),
        ]);
    }

    private function filters(ProductReport $report): ReportFilters
    {
        $period = DatePresets::all()[$this->period] ?? null;

        if ($period === null) {
            $period = ProductHistory::allTime($this->productId);
        }

        return ReportFilters::forReport($report, $period['from'], $period['to'], productId: $this->productId);
    }

    private function canSeeReport(ProductReport $report): bool
    {
        return (bool) Auth::user()?->canAccessReports() && (bool) ReportRegistry::find($report->key())?->canAccess();
    }

    private function exportUrl(string $route, ReportFilters $filters): string
    {
        return route($route, [
            'type' => 'product',
            'product_id' => $this->productId,
            'date_from' => Carbon::parse($filters->from)->toDateString(),
            'date_to' => Carbon::parse($filters->to)->toDateString(),
        ]);
    }
}
