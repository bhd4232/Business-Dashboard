<?php

namespace App\Reports\Definitions;

use App\Models\Supplier;
use App\Reports\ReportBreakdown;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportMetric;
use App\Services\ReportService;
use Illuminate\Support\Collection;

class SupplierDuesReport extends ReportDefinition
{
    /** How many suppliers the "biggest dues" table lists. */
    private const BIGGEST = 10;

    /** @var Collection<int, Supplier>|null read once: the cards, the chart and the list use the same suppliers */
    private ?Collection $dues = null;

    public function key(): string
    {
        return 'supplier-dues';
    }

    public function title(): string
    {
        return __('Supplier Due Report');
    }

    public function description(): string
    {
        return __('Suppliers with outstanding payables.');
    }

    public function group(): string
    {
        return self::GROUP_PURCHASING;
    }

    public function icon(): string
    {
        return 'heroicon-o-building-storefront';
    }

    public function filename(): string
    {
        return 'supplier-due-report';
    }

    public function emptyHeading(): string
    {
        return __('No supplier payables found');
    }

    public function usesDateRange(): bool
    {
        return false;
    }

    /** The same people who see the supplier screens (purchasing permission). */
    public function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Supplier::class) ?? false;
    }

    public function metrics(ReportFilters $filters): array
    {
        $dues = $this->dues();
        $total = (float) $dues->sum(fn (Supplier $supplier): float => (float) $supplier->current_balance);
        $biggest = $dues->first();

        $largest = ReportMetric::money('biggest', __('Biggest due'), (float) ($biggest?->current_balance ?? 0))
            ->icon('heroicon-o-arrow-trending-up')
            ->tone('warning');

        if ($biggest !== null) {
            $largest->sub('Owed to :name', ['name' => (string) $biggest->name]);
        }

        return [
            ReportMetric::money('payable', __('Total payable'), $total)
                ->icon('heroicon-o-banknotes')
                ->tone($total > 0 ? 'danger' : 'gray')
                ->lead()
                ->hint(__('What the purchase invoices say we still owe: the due of received purchases and opening balances, less the payments made to suppliers.')),
            ReportMetric::number('suppliers', __('Suppliers owed'), $dues->count())
                ->icon('heroicon-o-building-storefront'),
            $largest,
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        return [
            ReportBreakdown::make('biggest', __('Biggest dues'))
                ->columns([
                    ReportColumn::text('supplier', __('Supplier')),
                    ReportColumn::text('phone', __('Phone'))->copyable(),
                    ReportColumn::money('payable', __('Payable')),
                ])
                ->rows($this->dues()->take(self::BIGGEST)->map(fn (Supplier $supplier): array => $this->row($supplier))->values())
                ->bar('payable')
                ->wide(),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        return [
            ReportColumn::text('supplier', __('Supplier')),
            ReportColumn::text('phone', __('Phone'))->copyable(),
            ReportColumn::text('company', __('Company')),
            ReportColumn::money('payable', __('Payable'))->sum(),
        ];
    }

    public function rows(ReportFilters $filters): iterable
    {
        return $this->dues()
            ->sortBy('id')
            ->values()
            ->map(fn (Supplier $supplier): array => $this->row($supplier));
    }

    public function screenSort(): ?array
    {
        return ['payable', 'desc'];
    }

    /** @return Collection<int, Supplier> biggest due first */
    private function dues(): Collection
    {
        return $this->dues ??= app(ReportService::class)->supplierDuesForExport()
            ->collect()
            ->sortByDesc(fn (Supplier $supplier): float => (float) $supplier->current_balance)
            ->values();
    }

    /** @return array<string, mixed> */
    private function row(Supplier $supplier): array
    {
        return [
            'supplier' => $supplier->name,
            'phone' => $supplier->phone,
            'company' => $supplier->company_name,
            'payable' => $supplier->current_balance,
        ];
    }
}
