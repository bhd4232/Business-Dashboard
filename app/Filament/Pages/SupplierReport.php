<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Reports as ReportsCluster;
use App\Models\Supplier;
use App\Services\SupplierReportService;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Supplier-wise report: purchase dates, landed cost, sales, damaged and short
 * units, gross and net profit — for one product or all of a supplier's
 * products, with a one-click PDF (SupplierReportService documents the rules).
 */
class SupplierReport extends Page
{
    protected static ?string $cluster = ReportsCluster::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected string $view = 'filament.pages.supplier-report';

    public ?string $supplierId = '';

    public ?string $productId = '';

    public ?string $dateFrom = '';

    public ?string $dateTo = '';

    public static function getNavigationLabel(): string
    {
        return __('Supplier Report');
    }

    public function getTitle(): string
    {
        return __('Supplier Report');
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->canAccessReports() ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->supplierId = (string) request('supplier', '');
        $this->productId = (string) request('product', '');
        $this->dateFrom = (string) request('date_from', '');
        $this->dateTo = (string) request('date_to', '');

        $this->filtersForm->fill([
            'supplierId' => $this->supplierId ?: null,
            'productId' => $this->productId ?: null,
            'dateFrom' => $this->dateFrom ?: null,
            'dateTo' => $this->dateTo ?: null,
        ]);
    }

    public function updatedSupplierId(): void
    {
        $this->productId = '';
    }

    /** The product and the purchase dates only mean something once a supplier is picked. */
    public function filtersForm(Schema $schema): Schema
    {
        $picked = fn (): bool => $this->supplier() !== null;

        return $schema->components([
            Grid::make(['default' => 2, 'lg' => 4])->schema([
                Select::make('supplierId')
                    ->label(__('Supplier'))
                    ->placeholder(__('Select a supplier'))
                    ->options(fn (): array => $this->supplierOptions())
                    ->searchable()
                    ->live()
                    ->columnSpan(['default' => 2, 'lg' => 1]),
                Select::make('productId')
                    ->label(__('Product'))
                    ->placeholder(__('All products'))
                    ->options(fn (): array => $this->productOptions())
                    ->searchable()
                    ->live()
                    ->visible($picked)
                    ->columnSpan(['default' => 2, 'lg' => 1]),
                DatePicker::make('dateFrom')
                    ->placeholder(__('Any date'))
                    ->label(__('Purchased from'))
                    ->closeOnDateSelection()
                    ->live()
                    ->visible($picked),
                DatePicker::make('dateTo')
                    ->placeholder(__('Any date'))
                    ->label(__('Purchased to'))
                    ->closeOnDateSelection()
                    ->live()
                    ->visible($picked),
            ]),
        ]);
    }

    public function supplierOptions(): array
    {
        return Supplier::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function productOptions(): array
    {
        $supplier = $this->supplier();

        return $supplier ? app(SupplierReportService::class)->productOptions($supplier) : [];
    }

    public function report(): ?array
    {
        $supplier = $this->supplier();

        if (! $supplier) {
            return null;
        }

        return app(SupplierReportService::class)->build(
            $supplier,
            $this->date($this->dateFrom),
            $this->date($this->dateTo),
            filled($this->productId) ? (int) $this->productId : null,
        );
    }

    public function pdfUrl(): ?string
    {
        if (! $this->supplier() || ! (Auth::user()?->canExportReports() ?? false)) {
            return null;
        }

        return route('reports.supplier.pdf', array_filter([
            'supplier' => $this->supplierId,
            'product' => $this->productId,
            'date_from' => $this->date($this->dateFrom)?->toDateString(),
            'date_to' => $this->date($this->dateTo)?->toDateString(),
        ], filled(...)));
    }

    public function money(float|int|string|null $amount): string
    {
        return MoneyFormatter::screenCurrency($amount);
    }

    public function number(float|int|string|null $amount): string
    {
        return MoneyFormatter::screenNumber($amount);
    }

    private function supplier(): ?Supplier
    {
        return ctype_digit((string) $this->supplierId) ? Supplier::query()->find((int) $this->supplierId) : null;
    }

    private function date(?string $value): ?Carbon
    {
        try {
            return filled($value) ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
