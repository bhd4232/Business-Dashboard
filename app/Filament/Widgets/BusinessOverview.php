<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Purchases\PurchaseResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Resources\TransactionLedgers\TransactionLedgerResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Services\CustomerDueAlertService;
use App\Services\LowStockAlertService;
use App\Services\ReportService;
use App\Support\DrilldownStat;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Every stat card except Account Balance opens a modal listing the records
 * behind that number (dashboard drilldown, 09_DASHBOARD_WOOCOMMERCE_SECURITY_PLAN.md
 * step 1.2). Stays a StatsOverviewWidget (not a bespoke Widget) so the grid,
 * spacing, and responsive columns are byte-identical to every other stats
 * widget in the app — only the view is swapped to also render action modals.
 */
class BusinessOverview extends StatsOverviewWidget implements HasActions
{
    use GuardsWidgetRendering;
    use InteractsWithActions;

    protected ?string $heading = null;

    protected ?string $description = null;

    protected function getHeading(): ?string
    {
        return __('Business Overview');
    }

    protected function getDescription(): ?string
    {
        return __('Today and current balance summary');
    }

    protected string $view = 'filament.widgets.business-overview';

    protected int $drilldownLimit = 50;

    /**
     * Keep the overview dense on both phone and desktop while retaining
     * Filament's native responsive grid implementation.
     *
     * @return array<string, int>
     */
    protected function getColumns(): array
    {
        return match ($this->visibleStatCount()) {
            2 => ['default' => 2, 'lg' => 2, 'xl' => 2],
            4 => ['default' => 2, 'lg' => 4, 'xl' => 4],
            6 => ['default' => 2, 'lg' => 3, 'xl' => 6],
            10 => ['default' => 2, 'lg' => 5, 'xl' => 5],
            default => ['default' => 2, 'lg' => 5, 'xl' => 6],
        };
    }

    protected function visibleStatCount(): int
    {
        $user = Auth::user();

        return (($user?->hasPermission('sales.view') ?? false) ? 4 : 0)
            + (($user?->hasPermission('purchasing.view') ?? false) ? 4 : 0)
            + (($user?->hasPermission('accounts.view') ?? false) ? 2 : 0)
            + (($user?->hasPermission('inventory.view') ?? false) ? 2 : 0);
    }

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user !== null && (
            $user->hasPermission('sales.view')
            || $user->hasPermission('purchasing.view')
            || $user->hasPermission('accounts.view')
            || $user->hasPermission('inventory.view')
        );
    }

    protected function getStats(): array
    {
        $summary = app(ReportService::class)->dashboardSummary();
        $user = Auth::user();
        $canSales = $user?->hasPermission('sales.view') ?? false;
        $canPurchasing = $user?->hasPermission('purchasing.view') ?? false;
        $canAccounts = $user?->hasPermission('accounts.view') ?? false;
        $canInventory = $user?->hasPermission('inventory.view') ?? false;

        $stats = [];

        if ($canSales) {
            $stats[] = Stat::make(__('Today Sales'), $this->money($summary['sales_today']))
                ->icon(Heroicon::OutlinedDocumentCurrencyBangladeshi)
                ->color('success')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewTodaySales')"), merge: true);
            $stats[] = Stat::make(__('Storefront Pending'), $summary['storefront_pending_orders'])
                ->icon(Heroicon::OutlinedShoppingBag)
                ->color($summary['storefront_pending_orders'] > 0 ? 'warning' : 'success')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewStorefrontPending')"), merge: true);
        }

        if ($canPurchasing) {
            $stats[] = Stat::make(__('Today Purchases'), $this->money($summary['purchases_today']))
                ->icon(Heroicon::OutlinedShoppingBag)
                ->color('warning')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewTodayPurchases')"), merge: true);
            $stats[] = Stat::make(__('Purchases in progress'), $summary['purchases_in_progress'])
                ->icon(Heroicon::OutlinedTruck)
                ->color($summary['purchases_in_progress'] > 0 ? 'warning' : 'success')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewPurchasesInProgress')"), merge: true);
        }

        if ($canSales) {
            $stats[] = Stat::make(__('Customer Payments'), $this->money($summary['customer_payments_today']))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('success')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewCustomerPayments')"), merge: true);
        }

        if ($canPurchasing) {
            $stats[] = Stat::make(__('Supplier Payments'), $this->money($summary['supplier_payments_today']))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('danger')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewSupplierPayments')"), merge: true);
        }

        if ($canAccounts) {
            $stats[] = Stat::make(__('Today Expenses'), $this->money($summary['expenses_today']))
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->color('danger')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewTodayExpenses')"), merge: true);
        }

        if ($canSales) {
            $stats[] = Stat::make(__('Customer Due'), $this->money($summary['customer_due']))
                ->icon(Heroicon::OutlinedUserGroup)
                ->color('warning')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewCustomerDue')"), merge: true);
        }

        if ($canPurchasing) {
            $stats[] = Stat::make(__('Supplier Payable'), $this->money($summary['supplier_due']))
                ->icon(Heroicon::OutlinedBuildingStorefront)
                ->color('warning')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewSupplierPayable')"), merge: true);
        }

        if ($canAccounts) {
            $stats[] = Stat::make(__('Account Balance'), $this->money($summary['account_balance']))
                ->icon(Heroicon::OutlinedWallet)
                ->color('success')
                ->url(AccountResource::getUrl('index'));
        }

        if ($canInventory) {
            $stats[] = Stat::make(__('Low Stock Items'), $summary['low_stock_count'])
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color($summary['low_stock_count'] > 0 ? 'danger' : 'success')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewLowStock')"), merge: true);
            $stats[] = Stat::make(__('Coming Soon Products'), $summary['coming_soon_count'])
                ->icon(Heroicon::OutlinedClock)
                ->color($summary['coming_soon_count'] > 0 ? 'warning' : 'success')
                ->extraAttributes(DrilldownStat::attributes("mountAction('viewComingSoon')"), merge: true);
        }

        foreach ($stats as $stat) {
            $stat->extraAttributes(['class' => 'zz-business-overview-stat'], merge: true);
        }

        return $stats;
    }

    protected function authorizeStat(string $permission): void
    {
        abort_unless(Auth::user()?->hasPermission($permission) ?? false, 403);
    }

    public function viewTodaySalesAction(): Action
    {
        $this->authorizeStat('sales.view');

        [$from, $to] = app(ReportService::class)->dateRange();
        $rows = app(ReportService::class)->sales($from, $to);

        return $this->drilldownAction(
            name: 'viewTodaySales',
            label: "Today's Sales",
            rows: $rows->take($this->drilldownLimit),
            total: $rows->count(),
            columns: [
                'Invoice' => fn (Order $order): string => $order->order_number ?? '—',
                'Customer' => fn (Order $order): string => $order->customer?->name ?? '—',
                'Status' => fn (Order $order): string => Lang::map(Order::STATUSES)[$order->status] ?? $order->status,
                'Amount' => fn (Order $order): string => $this->money($order->total_amount),
            ],
            emptyMessage: 'No sales recorded today yet.',
        );
    }

    public function viewStorefrontPendingAction(): Action
    {
        $this->authorizeStat('sales.view');

        $rows = app(ReportService::class)->storefrontPendingOrders($this->drilldownLimit);

        return $this->drilldownAction(
            name: 'viewStorefrontPending',
            label: 'Storefront Pending Orders',
            rows: $rows,
            total: $rows->count(),
            columns: [
                'Invoice' => fn (Order $order): string => $order->order_number ?? '—',
                'Customer' => fn (Order $order): string => $order->customer?->name ?? '—',
                'Source' => fn (Order $order): string => Lang::map(Order::SOURCES)[$order->source] ?? $order->source,
                'Amount' => fn (Order $order): string => $this->money($order->total_amount),
            ],
            emptyMessage: 'No pending storefront/offer orders.',
            seeAllUrl: OrderResource::getUrl('index', [
                'filters' => ['status' => ['value' => Order::STATUS_DRAFT]],
            ]),
            seeAllLabel: 'Open all pending orders',
        );
    }

    public function viewTodayPurchasesAction(): Action
    {
        $this->authorizeStat('purchasing.view');

        [$from, $to] = app(ReportService::class)->dateRange();
        $rows = app(ReportService::class)->purchases($from, $to);

        return $this->drilldownAction(
            name: 'viewTodayPurchases',
            label: "Today's Purchases",
            rows: $rows->take($this->drilldownLimit),
            total: $rows->count(),
            columns: [
                'Purchase #' => fn (Purchase $purchase): string => $purchase->purchase_number ?? '—',
                'Supplier' => fn (Purchase $purchase): string => $purchase->supplier?->name ?? '—',
                'Status' => fn (Purchase $purchase): string => Lang::map(Purchase::STATUSES)[$purchase->status] ?? $purchase->status,
                'Warehouse' => fn (Purchase $purchase): string => $purchase->warehouse?->name ?? '—',
                'Amount' => fn (Purchase $purchase): string => $this->money($purchase->total_amount),
            ],
            emptyMessage: 'No purchases recorded today yet.',
            seeAllUrl: PurchaseResource::getUrl('index'),
            seeAllLabel: __('Open purchases'),
        );
    }

    public function viewPurchasesInProgressAction(): Action
    {
        $this->authorizeStat('purchasing.view');

        $reports = app(ReportService::class);
        $rows = $reports->purchasesInProgress($this->drilldownLimit);

        return $this->drilldownAction(
            name: 'viewPurchasesInProgress',
            label: __('Purchases in progress'),
            rows: $rows,
            total: $reports->purchasesInProgressCount(),
            columns: [
                'Purchase #' => fn (Purchase $purchase): string => $purchase->purchase_number ?? '—',
                'Supplier' => fn (Purchase $purchase): string => $purchase->supplier?->name ?? '—',
                'Status' => fn (Purchase $purchase): string => Lang::map(Purchase::STATUSES)[$purchase->status] ?? $purchase->status,
                'Warehouse' => fn (Purchase $purchase): string => $purchase->warehouse?->name ?? '—',
                'Amount' => fn (Purchase $purchase): string => $this->money($purchase->total_amount),
            ],
            emptyMessage: __('No purchase is in progress.'),
            seeAllUrl: PurchaseResource::getUrl('index'),
            seeAllLabel: __('Open purchases'),
        );
    }

    public function viewCustomerPaymentsAction(): Action
    {
        $this->authorizeStat('sales.view');

        [$from, $to] = app(ReportService::class)->dateRange();

        return $this->ledgerDrilldownAction(
            name: 'viewCustomerPayments',
            label: "Today's Customer Payments",
            type: 'customer_payment',
            from: $from,
            to: $to,
            emptyMessage: 'No customer payments recorded today yet.',
        );
    }

    public function viewSupplierPaymentsAction(): Action
    {
        $this->authorizeStat('purchasing.view');

        [$from, $to] = app(ReportService::class)->dateRange();

        return $this->ledgerDrilldownAction(
            name: 'viewSupplierPayments',
            label: "Today's Supplier Payments",
            type: 'supplier_payment',
            from: $from,
            to: $to,
            emptyMessage: 'No supplier payments recorded today yet.',
        );
    }

    public function viewTodayExpensesAction(): Action
    {
        $this->authorizeStat('accounts.view');

        [$from, $to] = app(ReportService::class)->dateRange();
        $rows = app(ReportService::class)->expenses($from, $to);

        return $this->drilldownAction(
            name: 'viewTodayExpenses',
            label: "Today's Expenses",
            rows: $rows->take($this->drilldownLimit),
            total: $rows->count(),
            columns: [
                'Category' => fn ($expense): string => $expense->category?->name ?? '—',
                'Account' => fn ($expense): string => $expense->account?->name ?? '—',
                'Note' => fn ($expense): string => $expense->note ?? '—',
                'Amount' => fn ($expense): string => $this->money($expense->amount),
            ],
            emptyMessage: 'No expenses recorded today yet.',
            seeAllUrl: ExpenseResource::getUrl('index'),
            seeAllLabel: 'Open expenses',
        );
    }

    public function viewCustomerDueAction(): Action
    {
        $this->authorizeStat('sales.view');

        $rows = app(CustomerDueAlertService::class)->customers($this->drilldownLimit);
        $total = app(CustomerDueAlertService::class)->count();

        return $this->drilldownAction(
            name: 'viewCustomerDue',
            label: 'Customers With Due',
            rows: $rows,
            total: $total,
            columns: [
                'Customer' => fn ($customer): string => $customer->name ?? '—',
                'Phone' => fn ($customer): string => $customer->phone ?? '—',
                'Due' => fn ($customer): string => $this->money($customer->current_balance),
            ],
            emptyMessage: 'No customer has an outstanding due.',
            seeAllUrl: CustomerResource::getUrl('index', [
                'filters' => ['has_due' => ['isActive' => true]],
            ]),
            seeAllLabel: 'Open customers with due',
        );
    }

    public function viewSupplierPayableAction(): Action
    {
        $this->authorizeStat('purchasing.view');

        $rows = app(ReportService::class)->supplierDues();

        return $this->drilldownAction(
            name: 'viewSupplierPayable',
            label: 'Suppliers Payable',
            rows: $rows->take($this->drilldownLimit),
            total: $rows->count(),
            columns: [
                'Supplier' => fn ($supplier): string => $supplier->name ?? '—',
                'Phone' => fn ($supplier): string => $supplier->phone ?? '—',
                'Payable' => fn ($supplier): string => $this->money($supplier->current_balance),
            ],
            emptyMessage: 'No supplier has an outstanding payable.',
            seeAllUrl: SupplierResource::getUrl('index'),
            seeAllLabel: 'Open suppliers',
        );
    }

    public function viewLowStockAction(): Action
    {
        $this->authorizeStat('inventory.view');

        $rows = app(LowStockAlertService::class)->products($this->drilldownLimit);
        $total = app(LowStockAlertService::class)->count();

        return $this->drilldownAction(
            name: 'viewLowStock',
            label: 'Low Stock Items',
            rows: $rows,
            total: $total,
            columns: [
                'Product' => fn (Product $product): string => $product->name,
                'SKU' => fn (Product $product): string => $product->sku ?? '—',
                'Stock' => fn (Product $product): string => (string) $product->stock,
                'Reorder Level' => fn (Product $product): string => (string) $product->reorder_level,
            ],
            emptyMessage: 'No product is at or below its reorder level.',
            seeAllUrl: ProductResource::getUrl('index', [
                'filters' => ['low_stock' => ['isActive' => true]],
            ]),
            seeAllLabel: 'Open low stock products',
        );
    }

    public function viewComingSoonAction(): Action
    {
        $this->authorizeStat('inventory.view');

        $rows = app(ReportService::class)->comingSoonProducts($this->drilldownLimit);

        return $this->drilldownAction(
            name: 'viewComingSoon',
            label: 'Coming Soon Products',
            rows: $rows,
            total: $rows->count(),
            columns: [
                'Product' => fn (Product $product): string => $product->name,
                'SKU' => fn (Product $product): string => $product->sku ?? '—',
            ],
            emptyMessage: 'No product is marked as coming soon.',
            seeAllUrl: ProductResource::getUrl('index', [
                'filters' => ['status' => ['value' => Product::STATUS_COMING_SOON]],
            ]),
            seeAllLabel: 'Open coming soon products',
        );
    }

    protected function ledgerDrilldownAction(string $name, string $label, string $type, CarbonInterface $from, CarbonInterface $to, string $emptyMessage): Action
    {
        $rows = $type === 'customer_payment'
            ? app(ReportService::class)->customerPayments($from, $to, $this->drilldownLimit)
            : app(ReportService::class)->supplierPayments($from, $to, $this->drilldownLimit);

        return $this->drilldownAction(
            name: $name,
            label: $label,
            rows: $rows,
            total: $rows->count(),
            columns: [
                'Account' => fn ($ledger): string => $ledger->account?->name ?? '—',
                'Note' => fn ($ledger): string => $ledger->note ?? '—',
                'Amount' => fn ($ledger): string => $this->money($ledger->amount),
            ],
            emptyMessage: $emptyMessage,
            seeAllUrl: (Auth::user()?->hasPermission('accounts.view') ?? false)
                ? TransactionLedgerResource::getUrl('index', [
                    'filters' => ['type' => ['value' => $type]],
                ])
                : null,
            seeAllLabel: 'Open transaction ledger',
        );
    }

    /**
     * @param  array<string, \Closure>  $columns
     */
    protected function drilldownAction(
        string $name,
        string $label,
        Collection $rows,
        int $total,
        array $columns,
        string $emptyMessage,
        ?string $seeAllUrl = null,
        ?string $seeAllLabel = null,
    ): Action {
        return Action::make($name)
            ->label($label)
            ->modalHeading($label)
            ->modalContent(fn () => view('filament.widgets.partials.dashboard-drilldown-list', [
                'rows' => $rows,
                'total' => $total,
                'columns' => $columns,
                'emptyMessage' => $emptyMessage,
                'seeAllUrl' => $seeAllUrl,
                'seeAllLabel' => $seeAllLabel,
            ]))
            ->modalWidth('2xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Close'));
    }

    protected function money(float|int|string $amount): string
    {
        return MoneyFormatter::screenCurrency($amount);
    }
}
