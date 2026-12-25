<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockPool;
use App\Models\Supplier;
use App\Models\TransactionLedger;
use App\Models\User;
use App\Reports\Definitions\CustomerDuesReport;
use App\Reports\Definitions\ExpensesReport;
use App\Reports\Definitions\LedgerReport;
use App\Reports\Definitions\LowStockReport;
use App\Reports\Definitions\StockReport;
use App\Reports\Figures\SalesFigures;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportFormatter;
use App\Services\AccountBalanceService;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

class StockMoneyReportsTest extends TestCase
{
    use InDefaultCompany;
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-24 12:00:00', config('app.timezone')));

        $this->company = Company::defaultCompany();
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
    }

    public function test_stock_report_values_products_and_variations_like_the_inventory_value_account(): void
    {
        $tools = Category::query()->create(['name' => 'Tools', 'slug' => 'tools']);
        $this->product('Hammer', stock: 10, cost: 50, price: 100, extra: ['category_id' => $tools->id, 'reorder_level' => 2]);
        $shirt = $this->product('Shirt', stock: 0, cost: 200, price: 400, extra: ['has_variants' => true, 'variant_attributes' => ['Size' => ['M', 'L']], 'reorder_level' => 1]);
        $shirt->variants()->create(['options' => ['Size' => 'M'], 'stock' => 3, 'is_active' => true, 'cost_price' => 250, 'sale_price' => 500]);
        $shirt->variants()->create(['options' => ['Size' => 'L'], 'stock' => 2, 'is_active' => true]);
        $shirt->variants()->create(['options' => ['Size' => 'XL'], 'stock' => 9, 'is_active' => false, 'cost_price' => 999]);
        $this->product('Empty box', stock: 0, cost: 30, price: 60);

        $report = new StockReport;
        $filters = ReportFilters::make();
        $metrics = $this->metrics($report, $filters);

        // Hammer 10 × 50, Shirt 3 × 250 + 2 × 200 (the product's cost), the inactive variation left out.
        $this->assertSame(1650.0, $metrics['stock_value']);
        $this->assertSame(app(AccountBalanceService::class)->inventoryValue($this->company->id), $metrics['stock_value']);
        // Hammer 10 × 100, Shirt 3 × 500 + 2 × 400.
        $this->assertSame(3300.0, $metrics['sale_value']);
        $this->assertSame(1650.0, $metrics['potential_profit']);
        $this->assertSame(3, $metrics['products']);
        $this->assertSame(15, $metrics['pieces']);
        $this->assertSame(1, $metrics['out_of_stock']);
        $this->assertSame(1, $metrics['low_stock']);

        $rows = collect($report->rows($filters))->keyBy('product');
        $this->assertSame(5, $rows['Shirt']['stock']);
        $this->assertSame(1150.0, $rows['Shirt']['stock_value']);
        $this->assertSame(230.0, $rows['Shirt']['cost']);
        $this->assertSame(1000.0, $rows['Hammer']['sale_value']);

        $categories = collect($report->breakdowns($filters)[0]->rows)->keyBy('name');
        $this->assertSame(500.0, $categories['Tools']['cost_value']);
        $this->assertSame(1150.0, $categories['No category']['cost_value']);
        $this->assertEqualsWithDelta($metrics['stock_value'], $categories->sum('cost_value'), 0.001);

        $chart = $report->charts($filters)[0];
        $this->assertSame(['No category', 'Tools'], $chart->labels);
        $this->assertSame([1150.0, 500.0], $chart->series[0]['data']);
    }

    public function test_stock_reports_show_no_cost_to_a_person_without_the_cost_permission(): void
    {
        $this->product('Hammer', stock: 1, cost: 50, price: 100, extra: ['reorder_level' => 5]);
        $this->actingAs(User::factory()->create(['role' => 'sales_staff', 'is_active' => true]));

        $filters = ReportFilters::make();

        foreach ([new StockReport, new LowStockReport] as $report) {
            $keys = array_map(fn ($column): string => $column->key, $report->columns($filters));
            $this->assertNotContains('cost', $keys);
            $this->assertNotContains('stock_value', $keys);

            foreach ($report->rows($filters) as $row) {
                $this->assertNull($row['cost']);
                $this->assertNull($row['stock_value']);
            }
        }

        $report = new StockReport;
        $metrics = $this->metrics($report, $filters);
        $this->assertArrayNotHasKey('stock_value', $metrics);
        $this->assertArrayNotHasKey('potential_profit', $metrics);
        $this->assertSame([100.0], $report->charts($filters)[0]->series[0]['data']);

        foreach ($report->breakdowns($filters) as $breakdown) {
            $keys = array_map(fn ($column): string => $column->key, $breakdown->columns);
            $this->assertNotContains('cost_value', $keys);
            $this->assertNotContains('profit', $keys);
            $this->assertNull($breakdown->rows[0]['cost_value']);
        }
    }

    public function test_a_shared_stock_pool_is_counted_once_when_every_company_is_shown(): void
    {
        $retail = $this->otherCompany();

        $owner = $this->product('Pooled Widget', stock: 0, cost: 40, price: 70);
        $mirror = null;
        $retailOnly = null;

        app(CompanyContext::class)->within($retail, function () use (&$mirror, &$retailOnly): void {
            $mirror = $this->product('Pooled Widget retail', stock: 0, cost: 45, price: 90, extra: ['reorder_level' => 20]);
            $retailOnly = $this->product('Retail only', stock: 4, cost: 10, price: 20);
        });

        $pool = StockPool::query()->create(['source_product_id' => $owner->id]);
        $owner->update(['stock_pool_id' => $pool->id]);
        $mirror->update(['stock_pool_id' => $pool->id]);
        StockMovement::query()->create(['product_id' => $owner->id, 'type' => 'opening', 'quantity' => 12]);

        $filters = ReportFilters::make();

        // One company: its own products only, the pool shown normally.
        $metrics = $this->metrics(new StockReport, $filters);
        $this->assertSame(1, $metrics['products']);
        $this->assertSame(12, $metrics['pieces']);
        $this->assertSame(480.0, $metrics['stock_value']);

        app(CompanyContext::class)->set($retail);
        $metrics = $this->metrics(new StockReport, $filters);
        $this->assertSame(2, $metrics['products']);
        $this->assertSame(16, $metrics['pieces']);
        $this->assertSame(580.0, $metrics['stock_value']);

        // Every company: the twelve shared pieces once, at the owning product's cost.
        app(CompanyContext::class)->all();
        $report = new StockReport;
        $metrics = $this->metrics($report, $filters);
        $this->assertSame(2, $metrics['products']);
        $this->assertSame(16, $metrics['pieces']);
        $this->assertSame(520.0, $metrics['stock_value']);
        $this->assertSame(['Pooled Widget', 'Retail only'], collect($report->rows($filters))->pluck('product')->sort()->values()->all());
        // The retail member runs low (12 of 20), so the pool is on the low stock list once.
        $this->assertSame(1, $metrics['low_stock']);
        $this->assertSame(['Pooled Widget'], collect((new LowStockReport)->rows($filters))->pluck('product')->all());
    }

    public function test_low_stock_report_shows_what_is_short_and_what_sold_in_thirty_days(): void
    {
        $fast = $this->product('Fast', stock: 10, cost: 5, price: 10, extra: ['reorder_level' => 9]);
        $slow = $this->product('Slow', stock: 2, cost: 5, price: 10, extra: ['reorder_level' => 8]);
        $this->product('Gone', stock: 0, cost: 5, price: 10, extra: ['reorder_level' => 3]);
        $this->product('Plenty', stock: 50, cost: 5, price: 10, extra: ['reorder_level' => 3]);

        $this->order('INV-RECENT', '2026-12-20', 'completed', $fast, 4);
        // Older than 30 days, and an unconfirmed order: neither counts.
        $this->order('INV-OLD', '2026-11-01', 'completed', $slow, 1);
        $this->order('INV-DRAFT', '2026-12-22', 'draft', $slow, 1);

        $report = new LowStockReport;
        $filters = ReportFilters::make();
        $metrics = $this->metrics($report, $filters);
        $rows = collect($report->rows($filters))->keyBy('product');

        $this->assertSame(['Fast', 'Gone', 'Slow'], collect($report->rows($filters))->pluck('product')->all());
        $this->assertSame(4, $rows['Fast']['sold_30']);
        $this->assertSame(0, $rows['Slow']['sold_30']);
        $this->assertSame(6, (int) $rows['Fast']['stock']);
        $this->assertSame(3, $rows['Fast']['short']);
        $this->assertSame(3, $metrics['low_stock']);
        $this->assertSame(1, $metrics['out_of_stock']);
        $this->assertSame(3 + 7 + 3, $metrics['short']);
        $this->assertSame(4, $metrics['sold_30']);
        $this->assertSame(['Fast'], $report->charts($filters)[0]->labels);
        $this->assertSame(3, $report->breakdowns($filters)[0]->rows[0]['products']);
    }

    public function test_a_stock_badge_keeps_zero_and_the_minus_sign_in_both_languages(): void
    {
        $badge = ReportColumn::badge('stock', 'Stock', 'warning');

        $this->assertSame('0', ReportFormatter::screen($badge, 0));
        $this->assertSame('-3', ReportFormatter::screen($badge, -3));

        app()->setLocale('bn');
        $this->assertSame('০', ReportFormatter::screen($badge, 0, true));
        $this->assertSame('-৩', ReportFormatter::screen($badge, -3, true));
    }

    public function test_expense_report_separates_supplier_costs_from_business_expenses(): void
    {
        $account = Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 10000, 'is_active' => true]);
        $rent = ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'rent']);
        $tea = ExpenseCategory::query()->create(['name' => 'Tea', 'slug' => 'tea']);
        $supplier = Supplier::query()->create(['name' => 'Guangzhou Co', 'phone' => '01800000001', 'is_active' => true]);

        $this->expense($account, $rent, 600, '2026-06-02');
        $this->expense($account, $tea, 200, '2026-06-05');
        $this->expense($account, $rent, 100, '2026-06-09');
        $this->expense($account, $tea, 500, '2026-06-05', ['supplier_id' => $supplier->id, 'supplier_cost_type' => 'shipping']);
        // Outside the period, and another company's expense.
        $this->expense($account, $rent, 999, '2026-07-01');

        app(CompanyContext::class)->within($this->otherCompany(), function (): void {
            $other = Account::query()->create(['name' => 'Other cash', 'type' => 'cash', 'opening_balance' => 10000, 'is_active' => true]);
            $category = ExpenseCategory::query()->create(['name' => 'Other rent', 'slug' => 'other-rent']);
            $this->expense($other, $category, 5000, '2026-06-03');
        });

        $report = new ExpensesReport;
        $filters = ReportFilters::make('2026-06-01', '2026-06-10');
        $metrics = $this->metrics($report, $filters);

        $this->assertSame(900.0, $metrics['business']);
        $this->assertSame((new SalesFigures($filters->from, $filters->to))->expenseTotal(), $metrics['business']);
        $this->assertSame(500.0, $metrics['supplier']);
        $this->assertSame(1400.0, $metrics['total']);
        $this->assertSame(4, $metrics['count']);
        $this->assertSame(90.0, $metrics['daily']);
        $this->assertSame(700.0, $metrics['biggest_category']);

        [$byCategory, $byAccount] = $report->breakdowns($filters);
        $this->assertSame(['Rent', 'Tea'], array_column($byCategory->rows, 'name'));
        $this->assertSame([77.8, 22.2], array_column($byCategory->rows, 'share'));
        $this->assertSame(['name' => 'Cash box', 'count' => 4, 'business' => 900.0, 'supplier' => 500.0, 'resellers' => 0.0, 'total' => 1400.0], $byAccount->rows[0]);

        [$categoryChart, $trend] = $report->charts($filters);
        $this->assertSame([700.0, 200.0], $categoryChart->series[0]['data']);
        $this->assertCount(10, $trend->labels);
        $this->assertSame(900.0, array_sum($trend->series[0]['data']));

        $suppliers = collect($report->rows($filters))->pluck('supplier')->filter()->values()->all();
        $this->assertSame(['Guangzhou Co · Shipping'], $suppliers);
    }

    public function test_ledger_report_leaves_transfers_between_own_accounts_out_of_the_totals(): void
    {
        $cash = Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 10000, 'is_active' => true]);
        $bank = Account::query()->create(['name' => 'City Bank', 'type' => 'bank', 'opening_balance' => 0, 'is_active' => true]);

        $this->ledger($cash, 'customer_payment', 'in', 1000);
        $this->ledger($cash, 'expense', 'out', 300);
        $this->ledger($cash, 'fund_transfer', 'out', 2000);
        $this->ledger($bank, 'fund_transfer', 'in', 2000);
        $this->ledger($cash, 'fund_transfer_cost', 'out', 10);

        app(CompanyContext::class)->within($this->otherCompany(), function (): void {
            $other = Account::query()->create(['name' => 'Other cash', 'type' => 'cash', 'opening_balance' => 0, 'is_active' => true]);
            $this->ledger($other, 'customer_payment', 'in', 7777);
        });

        $report = new LedgerReport;
        $filters = ReportFilters::make('2026-06-01', '2026-06-30');
        $metrics = $this->metrics($report, $filters);

        $this->assertSame(1000.0, $metrics['money_in']);
        $this->assertSame(310.0, $metrics['money_out']);
        $this->assertSame(690.0, $metrics['net']);
        $this->assertSame(2000.0, $metrics['transfers']);

        [$byAccount, $byType] = $report->breakdowns($filters);
        $accounts = collect($byAccount->rows)->keyBy('name');
        $this->assertSame(['name' => 'Cash box', 'in' => 1000.0, 'out' => 310.0, 'transfers' => -2000.0, 'change' => -1310.0], $accounts['Cash box']);
        $this->assertSame(2000.0, $accounts['City Bank']['change']);
        $this->assertSame(['Customer Payment', 'Expense', 'Fund Transfer Cost'], array_column($byType->rows, 'name'));

        $chart = $report->charts($filters)[0];
        $this->assertSame(1000.0, array_sum($chart->series[0]['data']));
        $this->assertSame(310.0, array_sum($chart->series[1]['data']));
        $this->assertCount(5, collect($report->rows($filters)));
    }

    public function test_customer_due_report_ages_the_due_and_the_parts_add_up_to_the_total(): void
    {
        $account = Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 0, 'is_active' => true]);
        $product = $this->product('Goods', stock: 1000, cost: 5, price: 100);

        $old = Customer::query()->create(['name' => 'Old Buyer', 'phone' => '01700000001', 'opening_balance' => 500, 'is_active' => true]);
        $this->order('INV-A', '2026-12-10', 'completed', $product, 1, $old);
        $this->order('INV-B', '2026-11-10', 'completed', $product, 2, $old);
        $this->order('INV-C', '2026-10-05', 'completed', $product, 3, $old);
        $this->order('INV-D', '2026-08-01', 'completed', $product, 4, $old);

        // Money received without naming an order settles the oldest due first: the old books, then INV-D.
        $payer = Customer::query()->create(['name' => 'Payer', 'phone' => '01700000002', 'opening_balance' => 0, 'is_active' => true]);
        $this->order('INV-E', '2026-12-20', 'completed', $product, 2, $payer);
        $this->order('INV-F', '2026-08-01', 'completed', $product, 3, $payer);
        CustomerPayment::query()->create(['customer_id' => $payer->id, 'account_id' => $account->id, 'amount' => 250, 'payment_date' => '2026-12-21', 'method' => 'cash']);

        Customer::query()->create(['name' => 'Settled', 'phone' => '01700000003', 'opening_balance' => 0, 'is_active' => true]);

        app(CompanyContext::class)->within($this->otherCompany(), function (): void {
            Customer::query()->create(['name' => 'Elsewhere', 'phone' => '01700000004', 'opening_balance' => 900, 'is_active' => true]);
        });

        $report = new CustomerDuesReport;
        $filters = ReportFilters::make();
        $rows = collect($report->rows($filters))->keyBy('customer');

        $this->assertSame(['Old Buyer', 'Payer'], $rows->keys()->all());
        $this->assertSame(1500.0, $rows['Old Buyer']['due']);
        $this->assertSame([100.0, 200.0, 300.0, 400.0, 500.0], $this->ages($rows['Old Buyer']));
        $this->assertSame(250.0, $rows['Payer']['due']);
        $this->assertSame([200.0, 0.0, 0.0, 50.0, 0.0], $this->ages($rows['Payer']));

        $metrics = $this->metrics($report, $filters);
        $this->assertSame(1750.0, $metrics['total_due']);
        $this->assertSame(app(AccountBalanceService::class)->customerDue($this->company->id), $metrics['total_due']);
        $this->assertSame(2, $metrics['customers']);
        $this->assertSame(875.0, $metrics['average']);
        $this->assertSame(450.0, $metrics['over_90']);

        $this->assertSame([300.0, 200.0, 300.0, 450.0, 500.0], $report->charts($filters)[0]->series[0]['data']);
        [$ageing, $debtors] = $report->breakdowns($filters);
        $this->assertSame(1750.0, array_sum(array_column($ageing->rows, 'amount')));
        $this->assertSame(2, $ageing->rows[0]['customers']);
        $this->assertSame(['Old Buyer', 'Payer'], array_column($debtors->rows, 'customer'));
        $this->assertSame('01700000001', $debtors->rows[0]['phone']);
    }

    /** @return array<string, float|int|null> */
    private function metrics(ReportDefinition $report, ReportFilters $filters): array
    {
        return collect($report->metrics($filters))->mapWithKeys(fn ($metric): array => [$metric->key => $metric->value])->all();
    }

    /** @param  array<string, mixed>  $row */
    private function ages(array $row): array
    {
        return [$row['d0_30'], $row['d31_60'], $row['d61_90'], $row['d90'], $row['old']];
    }

    /** @param  array<string, mixed>  $extra */
    private function product(string $name, int $stock, float $cost, float $price, array $extra = []): Product
    {
        $product = Product::query()->create([
            'name' => $name,
            'sku' => str($name)->slug()->upper()->toString(),
            'unit' => 'pcs',
            'cost_price' => $cost,
            'sale_price' => $price,
            'price' => $price,
            'stock' => 0,
            'reorder_level' => 0,
            'is_active' => true,
            ...$extra,
        ]);

        if ($stock > 0) {
            StockMovement::query()->create(['product_id' => $product->id, 'type' => 'opening', 'quantity' => $stock]);
        }

        return $product->refresh();
    }

    private function order(string $number, string $date, string $status, Product $product, int $quantity, ?Customer $customer = null): Order
    {
        $order = Order::query()->create([
            'order_number' => $number,
            'customer_id' => ($customer ?? Customer::query()->firstOrCreate(['name' => 'Buyer'], ['is_active' => true]))->id,
            'order_date' => $date,
            'status' => $status,
            'delivery_method' => Order::DELIVERY_PICKUP,
        ]);
        OrderItem::query()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => (float) $product->sale_price]);

        return $order->refresh();
    }

    /** @param  array<string, mixed>  $extra */
    private function expense(Account $account, ExpenseCategory $category, float $amount, string $date, array $extra = []): Expense
    {
        return Expense::query()->create([
            'expense_category_id' => $category->id,
            'account_id' => $account->id,
            'amount' => $amount,
            'expense_date' => $date,
            ...$extra,
        ]);
    }

    private function ledger(Account $account, string $type, string $direction, float $amount): TransactionLedger
    {
        return TransactionLedger::query()->create([
            'account_id' => $account->id,
            'company_id' => $account->company_id,
            'type' => $type,
            'direction' => $direction,
            'amount' => $amount,
            'transaction_date' => '2026-06-15',
        ]);
    }

    private function otherCompany(): Company
    {
        return Company::query()->firstOrCreate(['slug' => 'retail-test'], [
            'name' => 'Retail Test',
            'invoice_prefix' => 'RTL',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
    }
}
