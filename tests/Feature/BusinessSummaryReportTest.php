<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\TransactionLedger;
use App\Models\User;
use App\Reports\Definitions\BusinessSummaryReport;
use App\Reports\Definitions\SalesReport;
use App\Reports\Figures\SalesFigures;
use App\Reports\ReportFilters;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

class BusinessSummaryReportTest extends TestCase
{
    use InDefaultCompany;
    use RefreshDatabase;

    private const FROM = '2026-06-01';

    private const TO = '2026-06-30';

    public function test_sales_costs_loss_and_profit_add_up_across_the_reports(): void
    {
        $this->actingAs(User::factory()->create());
        $this->scenario();

        $report = new BusinessSummaryReport;
        $filters = $this->filters();
        $metrics = $this->values($report->metrics($filters));

        // Counted: the completed order (3 caps + 60 delivery) and the confirmed one (2 caps + 100 delivery).
        $this->assertEquals(660, $metrics['sales']);
        $this->assertEquals(200, $metrics['cogs']);
        $this->assertEquals(80, $metrics['order_costs']);
        // The money paid for a supplier is not a business expense.
        $this->assertEquals(100, $metrics['expenses']);
        // The courier cost of the cancelled and of the returned order.
        $this->assertEquals(130, $metrics['loss']);
        // 660 − 200 − 80 − 100 − 130.
        $this->assertEquals(150, $metrics['net_profit']);
        $this->assertEquals(1, $metrics['delivered']);
        $this->assertEquals(1, $metrics['pending']);
        // Transfers between own accounts are not money in or out.
        $this->assertEquals(500, $metrics['money_in']);
        $this->assertEquals(150, $metrics['money_out']);

        $totals = (new SalesFigures($filters->from, $filters->to))->totals();
        $this->assertEquals($metrics['sales'], $totals['sales']);
        $this->assertEquals($metrics['net_profit'], $totals['net_profit']);

        // The profit and loss lines end on the same net profit, here and in the Sales report.
        foreach ([$report, new SalesReport] as $with) {
            $lines = $with->summary($filters);
            $this->assertEquals(150, $lines[array_key_last($lines)]['value']);
        }

        // The list day by day adds up to the cards.
        $rows = collect($report->rows($filters));
        $this->assertCount(30, $rows);
        $this->assertEquals(660, $rows->sum('sales'));
        $this->assertEquals(280, $rows->sum('cost'));
        $this->assertEquals(100, $rows->sum('expenses'));
        $this->assertEquals(130, $rows->sum('loss'));
        $this->assertEquals(150, $rows->sum('profit'));
        $this->assertEquals(500, $rows->sum('money_in'));
        $this->assertEquals(150, $rows->sum('money_out'));

        $breakdowns = collect($report->breakdowns($filters))->keyBy('key');
        $divisions = collect($breakdowns['division']->rows)->keyBy('name');
        $this->assertEquals(360, $divisions['Dhaka']['sales']);
        $this->assertEquals(300, $divisions['Chattogram']['sales']);
        $this->assertEquals(660, collect($breakdowns['status']->rows)->whereIn('name', ['Delivered', 'Being prepared'])->sum('value'));
        $this->assertEquals(660, collect($breakdowns['now']->rows)->firstWhere('name', 'Customers owe you')['amount']);
    }

    public function test_a_long_period_is_listed_month_by_month(): void
    {
        $this->actingAs(User::factory()->create());
        $this->scenario();

        $report = new BusinessSummaryReport;
        $filters = ReportFilters::make('2026-01-01', '2026-06-30');
        $rows = collect($report->rows($filters));

        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'], $rows->pluck('period')->all());
        $this->assertEquals(660, $rows->firstWhere('period', '2026-06')['sales']);
        $this->assertSame('month', $report->columns($filters)[0]->type);
    }

    public function test_a_person_without_cost_permission_sees_no_cost_or_profit(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'sales_staff']));
        $this->scenario();
        $this->assertFalse(User::currentCanSeeCostPrice());

        $report = new BusinessSummaryReport;
        $filters = $this->filters();
        $metrics = $this->values($report->metrics($filters));

        $this->assertArrayNotHasKey('net_profit', $metrics);
        $this->assertArrayNotHasKey('cogs', $metrics);
        $this->assertSame([], $report->summary($filters));
        $this->assertSame([], (new SalesReport)->summary($filters));
        $columns = collect($report->columns($filters))->pluck('key')->all();
        $this->assertNotContains('cost', $columns);
        $this->assertNotContains('profit', $columns);
        $now = collect(collect($report->breakdowns($filters))->keyBy('key')['now']->rows)->pluck('name')->all();
        $this->assertNotContains('Stock at cost price', $now);
        $this->assertNotContains('Cash, bank and mobile accounts', $now, 'Account balances are for people who may open Accounts.');

        foreach ([$report, new SalesReport] as $with) {
            foreach ($with->charts($filters) as $chart) {
                $this->assertNotContains('Profit from sales', array_column($chart->toArray()['datasets'] ?? [], 'label'));
            }
        }
    }

    public function test_orders_that_are_not_sales_show_no_due_cost_or_profit_in_the_list(): void
    {
        $this->actingAs(User::factory()->create());
        $this->scenario();

        $report = new SalesReport;
        $all = ReportFilters::make(self::FROM, self::TO, view: 'all');
        $rows = collect($report->rows($all))->keyBy('invoice');

        foreach (['INV-S-3', 'INV-S-4'] as $invoice) {
            foreach (['net', 'due', 'cost', 'profit'] as $key) {
                $this->assertNull($rows[$invoice][$key], "{$invoice} {$key}");
            }
        }

        // So the list of all orders totals the same money as the list of sales.
        $sold = collect($report->rows($this->filters()));
        foreach (['net', 'paid', 'due', 'cost', 'profit'] as $key) {
            $this->assertEquals($sold->sum($key), $rows->sum($key), $key);
        }
    }

    public function test_damaged_goods_do_not_show_their_cost_price_to_someone_who_may_not_see_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'sales_staff']));
        $this->scenario();
        StockMovement::query()->create([
            'product_id' => Product::query()->value('id'), 'type' => 'damage', 'quantity' => 1, 'reason' => 'Broken on the way back',
            'damage_source' => StockMovement::DAMAGE_SOURCE_CUSTOMER_RETURN,
            'reference_type' => Order::class, 'reference_id' => Order::query()->where('order_number', 'INV-S-4')->value('id'),
        ]);

        // Courier cost of the cancelled and returned orders only: not the 40 the cap cost.
        $this->assertEquals(130, $this->values((new BusinessSummaryReport)->metrics($this->filters()))['loss']);
        $this->assertEquals(130, $this->values((new SalesReport)->metrics($this->filters()))['loss']);
        $this->assertEquals(130, collect((new BusinessSummaryReport)->rows($this->filters()))->sum('loss'));

        $this->actingAs(User::factory()->create());
        $this->assertEquals(170, $this->values((new BusinessSummaryReport)->metrics($this->filters()))['loss']);
    }

    public function test_another_companys_orders_and_expenses_stay_out(): void
    {
        $this->actingAs(User::factory()->create());
        $this->scenario();

        $other = Company::query()->create(['name' => 'Other Co', 'code' => 'OTH', 'is_active' => true]);
        app(CompanyContext::class)->set($other);

        $metrics = $this->values((new BusinessSummaryReport)->metrics($this->filters()));

        $this->assertEquals(0, $metrics['sales']);
        $this->assertEquals(0, $metrics['expenses']);
        $this->assertEquals(0, $metrics['loss']);
        $this->assertEquals(0, $metrics['money_in']);
        $this->assertEquals(0, $metrics['money_out']);
    }

    private function scenario(): void
    {
        $cap = Product::query()->create([
            'name' => 'Cap', 'sku' => 'CAP-S', 'unit' => 'pcs', 'cost_price' => 40, 'sale_price' => 100, 'price' => 100,
            'stock' => 100, 'reorder_level' => 2, 'is_active' => true,
        ]);
        StockMovement::query()->create([
            'product_id' => $cap->id, 'type' => 'opening', 'quantity' => 100,
            'reference_type' => Product::class, 'reference_id' => $cap->id, 'note' => 'Opening stock',
        ]);
        $karim = Customer::query()->create(['name' => 'Karim', 'phone' => '01711000001', 'address' => 'Mirpur, Dhaka', 'is_active' => true]);
        $rahim = Customer::query()->create(['name' => 'Rahim', 'phone' => '01722000002', 'address' => 'Agrabad, Chattogram', 'is_active' => true]);

        $this->order('INV-S-1', $karim, 'completed', '2026-06-05', $cap, 3, ['shipping_fee' => 60], [OrderCost::HEAD_COURIER_DELIVERY => 70, OrderCost::HEAD_COD => 10]);
        $this->order('INV-S-2', $rahim, 'confirmed', '2026-06-10', $cap, 2, ['shipping_fee' => 100]);
        $this->order('INV-S-3', $karim, 'cancelled', '2026-06-12', $cap, 1, [], [OrderCost::HEAD_COURIER_DELIVERY => 80]);
        $this->order('INV-S-4', $rahim, 'returned', '2026-06-15', $cap, 1, [], [OrderCost::HEAD_COURIER_DELIVERY => 50]);

        $cash = Account::query()->create(['name' => 'Cash box', 'type' => 'cash', 'opening_balance' => 1000]);
        $rent = ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'rent']);
        $supplier = Supplier::query()->create(['name' => 'China Supplier', 'is_active' => true]);
        Expense::query()->create(['expense_category_id' => $rent->id, 'account_id' => $cash->id, 'amount' => 100, 'expense_date' => '2026-06-08']);
        Expense::query()->create(['expense_category_id' => $rent->id, 'account_id' => $cash->id, 'amount' => 50, 'expense_date' => '2026-06-09', 'supplier_id' => $supplier->id, 'supplier_cost_type' => Expense::SUPPLIER_COST_SHIPPING]);

        foreach ([['income', 'in', 500], ['fund_transfer', 'out', 1000], ['fund_transfer', 'in', 1000]] as [$type, $direction, $amount]) {
            TransactionLedger::query()->create(['account_id' => $cash->id, 'type' => $type, 'direction' => $direction, 'amount' => $amount, 'transaction_date' => '2026-06-20', 'note' => 'Test']);
        }
    }

    /**
     * @param  array<string, mixed>  $more
     * @param  array<string, float>  $costs
     */
    private function order(string $number, Customer $customer, string $status, string $date, Product $product, int $quantity, array $more = [], array $costs = []): void
    {
        $order = Order::query()->create([
            'order_number' => $number, 'customer_id' => $customer->id, 'order_date' => $date, 'status' => $status, ...$more,
        ]);
        OrderItem::query()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => 100]);

        foreach ($costs as $head => $amount) {
            OrderCost::query()->create(['order_id' => $order->id, 'cost_head' => $head, 'amount' => $amount]);
        }
    }

    private function filters(): ReportFilters
    {
        return ReportFilters::make(self::FROM, self::TO);
    }

    /** @return array<string, float|int|null> */
    private function values(array $metrics): array
    {
        return collect($metrics)->mapWithKeys(fn ($metric): array => [$metric->key => $metric->value])->all();
    }
}
