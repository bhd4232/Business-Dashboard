<?php

namespace App\Reports\Definitions;

use App\Models\Expense;
use App\Models\PurchaseReceipt;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use App\Reports\ReportBreakdown;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportLinks;
use App\Reports\ReportMetric;
use App\Reports\SupplierStatement;
use App\Services\SupplierAccountService;
use Illuminate\Support\Collection;

/**
 * Every supplier with an account, side by side: what the purchase invoices
 * say we owe, and what the supplier account says we owe.
 */
class SupplierAccountsReport extends ReportDefinition
{
    /** @var array<string, Collection<int, array{supplier: Supplier, statement: SupplierStatement}>> one statement per supplier per date */
    private array $accounts = [];

    public function key(): string
    {
        return 'supplier-accounts';
    }

    public function title(): string
    {
        return __('Supplier Accounts');
    }

    public function description(): string
    {
        return __('All supplier accounts: purchase invoice payable next to what the supplier account says we owe.');
    }

    public function group(): string
    {
        return self::GROUP_SUPPLIERS;
    }

    public function icon(): string
    {
        return 'heroicon-o-building-storefront';
    }

    public function filename(): string
    {
        return 'supplier-accounts';
    }

    public function emptyHeading(): string
    {
        return __('No supplier accounts found');
    }

    public function usesDateRange(): bool
    {
        return false;
    }

    public function usesAsOfDate(): bool
    {
        return true;
    }

    /** The same people who see the supplier screens (purchasing permission). */
    public function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Supplier::class) ?? false;
    }

    public function metrics(ReportFilters $filters): array
    {
        $rows = collect($this->rows($filters));

        if ($rows->isEmpty()) {
            return [];
        }

        $sum = fn (string $key): float => round((float) $rows->sum($key), 2);
        $balance = $sum('balance');
        $owed = $rows->filter(fn (array $row): bool => $row['balance'] > 0)->count();
        $notFinal = $this->accounts($filters)->reject(fn (array $account): bool => $account['statement']->isFinal())->count();

        $total = ReportMetric::money('balance', match (true) {
            $balance > 0 => __('Suppliers still get from us'),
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
            ->sub(':count suppliers to pay', ['count' => $owed])
            ->hint(__('All supplier accounts together: value of goods received, less goods the suppliers took, less customer advance they collected, less what we gave.'));

        if ($notFinal > 0) {
            $total->sub('NOT FINAL: a buy price is missing for :count suppliers.', ['count' => $notFinal]);
        }

        return [
            $total,
            ReportMetric::money('value_received', __('Value received'), $sum('value_received'))
                ->icon('heroicon-o-archive-box-arrow-down')
                ->tone('primary'),
            ReportMetric::money('goods_taken', __('Goods taken'), $sum('goods_taken'))
                ->icon('heroicon-o-arrow-up-tray'),
            ReportMetric::money('advance', __('Customer advance'), $sum('advance'))
                ->icon('heroicon-o-user-group'),
            ReportMetric::money('total_given', __('Total we gave'), $sum('total_given'))
                ->icon('heroicon-o-banknotes')
                ->tone('info'),
            ReportMetric::money('invoice_payable', __('Purchase invoice payable'), $sum('invoice_payable'))
                ->icon('heroicon-o-document-text')
                ->tone('warning')
                ->hint(__('What the purchase invoices say we owe these suppliers; the supplier account above is worked out separately.')),
        ];
    }

    public function breakdowns(ReportFilters $filters): array
    {
        return [
            ReportBreakdown::make('balances', __('Balance by supplier'))
                ->columns([
                    ReportColumn::text('supplier', __('Supplier'))->linkTo(
                        fn (array $row, ReportFilters $filters): ?string => ReportLinks::report('supplier-account', $filters, ['supplier_id' => $row['supplier_id']]),
                    ),
                    ReportColumn::money('value_received', __('Value received'))->sum(),
                    ReportColumn::money('total_given', __('Total we gave'))->sum(),
                    ReportColumn::money('balance', __('Supplier still gets from us'))->sum(),
                ])
                ->rows(collect($this->rows($filters))->sortByDesc('balance')->values())
                ->hint(__('A negative balance means we have given more than the goods are worth.'))
                ->bar('balance')
                ->wide(),
        ];
    }

    public function columns(ReportFilters $filters): array
    {
        return [
            ReportColumn::text('supplier', __('Supplier')),
            ReportColumn::text('phone', __('Phone'))->copyable(),
            ReportColumn::money('invoice_payable', __('Purchase invoice payable'))->sum(),
            ReportColumn::money('value_received', __('Value received'))->sum(),
            ReportColumn::money('goods_taken', __('Goods taken'))->sum(),
            ReportColumn::money('advance', __('Customer advance'))->sum(),
            ReportColumn::money('total_given', __('Total we gave'))->sum(),
            ReportColumn::money('balance', __('Supplier still gets from us'))->sum(),
        ];
    }

    public function rows(ReportFilters $filters): iterable
    {
        return $this->accounts($filters)
            ->map(function (array $account): array {
                ['supplier' => $supplier, 'statement' => $statement] = $account;

                return [
                    'supplier_id' => (int) $supplier->getKey(),
                    'supplier' => $supplier->name,
                    'phone' => $supplier->phone,
                    'invoice_payable' => $supplier->current_balance,
                    'value_received' => $statement->valueReceived,
                    'goods_taken' => $statement->goodsTaken,
                    'advance' => $statement->customerAdvance,
                    'total_given' => $statement->totalGiven(),
                    'balance' => $statement->balance(),
                ];
            });
    }

    public function screenSort(): ?array
    {
        return ['balance', 'desc'];
    }

    /** @return Collection<int, array{supplier: Supplier, statement: SupplierStatement}> */
    private function accounts(ReportFilters $filters): Collection
    {
        $service = app(SupplierAccountService::class);

        return $this->accounts[$filters->to->toDateString()] ??= $this->suppliersWithAnAccount()
            ->map(fn (Supplier $supplier): array => [
                'supplier' => $supplier,
                'statement' => $service->statement($supplier, $filters->to),
            ])
            ->values();
    }

    /**
     * @return Collection<int, Supplier>
     */
    private function suppliersWithAnAccount()
    {
        $ids = PurchaseReceipt::query()->pluck('supplier_id')
            ->merge(SupplierOrder::query()->pluck('supplier_id'))
            ->merge(Expense::query()->whereNotNull('supplier_id')->pluck('supplier_id'))
            ->merge(SupplierPayment::query()->where('for_supplier_account', true)->pluck('supplier_id'))
            ->unique();

        return Supplier::query()->whereIn('id', $ids)->orderBy('name')->get();
    }
}
