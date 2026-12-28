<?php

namespace App\Reports\Definitions;

use App\Filament\Pages\SupplierProductAccount;
use App\Models\Supplier;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportMetric;
use App\Reports\SupplierStatement;
use App\Services\SupplierAccountService;

class SupplierAccountReport extends ReportDefinition
{
    /** @var array<string, SupplierStatement|null> one statement per supplier and date, shared by the cards, summary() and rows() */
    private array $statements = [];

    public function key(): string
    {
        return 'supplier-account';
    }

    public function title(): string
    {
        return __('Supplier Account');
    }

    public function description(): string
    {
        return __('What we still owe one supplier: goods received, goods he took from our stock, customer advance he collected, and what we gave him.');
    }

    public function group(): string
    {
        return self::GROUP_SUPPLIERS;
    }

    public function icon(): string
    {
        return 'heroicon-o-scale';
    }

    public function filename(): string
    {
        return 'supplier-account';
    }

    public function emptyHeading(): string
    {
        return __('No goods found for this supplier');
    }

    public function usesDateRange(): bool
    {
        return false;
    }

    public function usesAsOfDate(): bool
    {
        return true;
    }

    public function usesSupplier(): bool
    {
        return true;
    }

    public function requiresSupplier(): bool
    {
        return true;
    }

    public function subject(ReportFilters $filters): ?string
    {
        return $filters->supplierId ? Supplier::query()->find($filters->supplierId)?->name : null;
    }

    /** The same people who see the supplier screens (purchasing permission). */
    public function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Supplier::class) ?? false;
    }

    public function summaryTitle(): string
    {
        return __('Account');
    }

    public function notice(ReportFilters $filters): ?string
    {
        return $this->statement($filters) === null
            ? __('Choose a supplier to see the account.')
            : null;
    }

    public function metrics(ReportFilters $filters): array
    {
        $statement = $this->statement($filters);

        if ($statement === null) {
            return [];
        }

        $balance = $statement->balance();

        $owed = ReportMetric::money('balance', match (true) {
            $balance > 0 => __('Supplier still gets from us'),
            $balance < 0 => __('We have given more than the goods are worth'),
            default => __('Settled'),
        }, abs($balance))
            ->icon('heroicon-o-scale')
            ->tone(match (true) {
                $balance > 0 => 'danger',
                $balance < 0 => 'success',
                default => 'gray',
            })
            ->lead()
            ->hint(__('Value of goods received, less goods the supplier took, less customer advance the supplier collected, less what we gave.'));

        if (! $statement->isFinal()) {
            $owed->sub('NOT FINAL: buy price missing for :count products.', ['count' => $statement->productsWithoutBuyPrice]);
        }

        return [
            $owed,
            ReportMetric::money('value_received', __('Value received'), $statement->valueReceived)
                ->icon('heroicon-o-archive-box-arrow-down')
                ->tone('primary')
                ->hint(__('Value of the goods received from the supplier, at the buy price on each receipt.')),
            ReportMetric::money('goods_taken', __('Goods taken'), $statement->goodsTaken)
                ->icon('heroicon-o-arrow-up-tray')
                ->hint(__('Goods the supplier took from our stock, at the supplier\'s buy price.')),
            ReportMetric::money('advance', __('Customer advance'), $statement->customerAdvance)
                ->icon('heroicon-o-user-group')
                ->hint(__('Advance the supplier collected from customers.')),
            ReportMetric::money('total_given', __('Total we gave'), $statement->totalGiven())
                ->icon('heroicon-o-banknotes')
                ->tone('info')
                ->sub('Cash :cash · shipping :shipping · ads :ads', [
                    'cash' => ['money', $statement->cash],
                    'shipping' => ['money', $statement->shipping],
                    'ads' => ['money', $statement->adCost],
                ]),
        ];
    }

    public function summary(ReportFilters $filters): array
    {
        return $this->statement($filters)?->lines() ?? [];
    }

    public function columns(ReportFilters $filters): array
    {
        return [
            // The product name opens that product's part of the account.
            ReportColumn::text('product', __('Product'))
                ->wrap()
                ->linkTo(fn (array $row, ReportFilters $filters): ?string => $filters->supplierId && isset($row['product_id'])
                    ? SupplierProductAccount::urlFor($filters->supplierId, (int) $row['product_id'], $filters->to->toDateString())
                    : null),
            ReportColumn::number('received', __('Received (pcs)'))->sum(),
            ReportColumn::number('sold', __('Sold (pcs)'))->sum(),
            ReportColumn::money('sales_amount', __('Sales amount'))->sum(),
            ReportColumn::money('avg_rate', __('Avg rate')),
            ReportColumn::number('damage', __('Damage (pcs)'))->sum(),
            ReportColumn::number('short', __('Short (pcs)'))->sum(),
            ReportColumn::number('stock', __('Stock (pcs)'))->sum(),
            ReportColumn::number('outside', __('Outside godown (pcs)'))->sum(),
            ReportColumn::number('taken', __('Taken by supplier (pcs)'))->sum(),
            ReportColumn::money('value_received', __('Value received'))->sum(),
            ReportColumn::money('goods_taken', __('Goods taken value'))->sum(),
            ReportColumn::money('advance', __('Customer advance'))->sum(),
            ReportColumn::number('difference', __('Difference (pcs)'))->sum(),
        ];
    }

    public function rows(ReportFilters $filters): iterable
    {
        return collect($this->statement($filters)?->products ?? []);
    }

    private function statement(ReportFilters $filters): ?SupplierStatement
    {
        $key = $filters->supplierId.'|'.$filters->to->toDateString();

        if (! array_key_exists($key, $this->statements)) {
            $this->statements[$key] = $this->build($filters);
        }

        return $this->statements[$key];
    }

    private function build(ReportFilters $filters): ?SupplierStatement
    {
        $supplier = $filters->supplierId ? Supplier::query()->find($filters->supplierId) : null;

        return $supplier ? app(SupplierAccountService::class)->statement($supplier, $filters->to) : null;
    }
}
