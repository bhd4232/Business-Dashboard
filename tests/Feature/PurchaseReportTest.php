<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Reports\Definitions\PurchasesReport;
use App\Reports\Definitions\SupplierAccountReport;
use App\Reports\Definitions\SupplierAccountsReport;
use App\Reports\Definitions\SupplierDuesReport;
use App\Reports\ReportBreakdown;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportMetric;
use App\Services\CompanyContext;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

class PurchaseReportTest extends TestCase
{
    use InDefaultCompany;
    use RefreshDatabase;

    private Supplier $supplier;

    private Product $cutter;

    private Product $blade;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        $this->supplier = Supplier::query()->create(['name' => 'Guangzhou Machines', 'opening_balance' => 0, 'is_active' => true]);
        $this->cutter = $this->product('Cutter', 100);
        // No selling price set: its expected sale value is missing and must be flagged.
        $this->blade = $this->product('Blade', 0);
    }

    public function test_the_period_and_what_is_coming_now_are_counted_once_each(): void
    {
        $this->seedPurchases();

        $metrics = $this->metrics(new PurchasesReport, $this->filters());

        // Draft 500 + shipped 1,625 + received 600; the cancelled 5,000 and the old 1,000 are not in today's period.
        $this->assertSame(2725.0, $metrics['purchases']);
        $this->assertSame(600.0, $metrics['received']);
        // Bought 90 days ago and still in China: "coming" ignores the chosen dates.
        $this->assertSame(1000.0, $metrics['in_china']);
        // Two shipments on one purchase: its value counts once.
        $this->assertSame(1625.0, $metrics['on_the_way']);
        // Shipped 30 x 100 + received (10 - 1 short - 1 damaged) x 100; the draft is not ordered yet.
        $this->assertSame(3800.0, $metrics['expected_sales']);
        $this->assertSame(1575.0, $metrics['expected_profit']);
        $this->assertSame(1200.0, $metrics['paid']);
        $this->assertSame(1525.0, $metrics['due']);

        $unpriced = collect((new PurchasesReport)->metrics($this->filters()))->firstWhere('key', 'expected_sales');
        $this->assertSame('1 products have no selling price', $unpriced->subLine());
    }

    public function test_the_list_follows_the_view_and_shows_status_tracking_and_arrival(): void
    {
        $this->seedPurchases();
        $report = new PurchasesReport;

        $numbers = fn (?string $view): array => collect($report->rows($this->filters($view)))
            ->pluck('purchase')->sort()->values()->all();

        $this->assertSame(['PUR-DRAFT', 'PUR-RECEIVED', 'PUR-SHIPPED'], $numbers(null));
        $this->assertSame(['PUR-OLD', 'PUR-SHIPPED'], $numbers('open'));
        $this->assertSame(['PUR-OLD'], $numbers('pending'));
        $this->assertSame(['PUR-SHIPPED'], $numbers('on_way'));
        $this->assertSame(['PUR-RECEIVED'], $numbers('received'));
        $this->assertSame(['PUR-DRAFT'], $numbers('draft'));
        $this->assertSame(['PUR-CANCELLED'], $numbers('cancelled'));

        $shipped = collect($report->rows($this->filters('on_way')))->first();
        $this->assertSame('on_the_way', $shipped['stage']);
        $this->assertSame('China port shipped', $shipped['status']);
        $this->assertSame('TRK-1 (COSCO), TRK-2 (Maersk)', $shipped['tracking']);
        $this->assertSame(LocalTime::now()->addDays(5)->toDateString(), $shipped['expected_arrival']->toDateString());
        $this->assertSame(1625.0, $shipped['total']);
        $this->assertSame(30, $shipped['pieces']);

        $labels = collect($report->columns($this->filters()))->map(fn (ReportColumn $column): string => $column->label);
        $this->assertTrue($labels->contains('Warehouse Charge'));
        $this->assertTrue($labels->contains('China to BD Costs'));

        $link = collect($report->columns($this->filters()))->firstWhere('key', 'purchase')->link;
        $this->assertStringContainsString("/purchases/{$shipped['id']}", $link($shipped, $this->filters()));
    }

    public function test_every_row_carries_every_column_and_the_open_breakdown_lists_what_is_coming(): void
    {
        $this->seedPurchases();
        $report = new PurchasesReport;
        $filters = $this->filters();

        foreach ([null, ...array_keys($report->views())] as $view) {
            $filtered = $this->filters($view);

            foreach ($report->rows($filtered) as $row) {
                foreach ($report->columns($filtered) as $column) {
                    $this->assertArrayHasKey($column->key, $row, "{$view}: {$column->key}");
                }
            }
        }

        $breakdowns = collect($report->breakdowns($filters))->keyBy('key');

        $this->assertSame(['PUR-SHIPPED', 'PUR-OLD'], array_column($breakdowns['open']->rows, 'purchase'));
        $this->assertSame(['Draft', 'On The Way', 'Received'], array_column($breakdowns['stages']->rows, 'name'));
        $this->assertSame(2725.0, $breakdowns['suppliers']->rows[0]['cost']);
        $this->assertSame(['Cutter', 'Blade'], array_column($breakdowns['products']->rows, 'name'));
        $this->assertNotEmpty($report->charts($filters));
    }

    public function test_the_received_date_is_the_day_it_was_marked_received(): void
    {
        $purchase = $this->purchase('PUR-ARRIVING', Purchase::STATUS_WAREHOUSE_UNLOADED, [[$this->cutter, 5, 50]]);
        $purchase->update(['status' => Purchase::STATUS_RECEIVED]);

        $row = collect((new PurchasesReport)->rows($this->filters('received')))->first();

        $this->assertSame(LocalTime::today(), $row['received_date']->toDateString());
    }

    public function test_expected_profit_and_buy_values_need_the_cost_permission(): void
    {
        $this->seedPurchases();
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $report = new PurchasesReport;

        $this->assertArrayNotHasKey('expected_profit', $this->metrics($report, $this->filters()));
        $this->assertNull(collect($report->columns($this->filters()))->firstWhere('key', 'profit'));
        $this->assertNull(collect($report->rows($this->filters()))->first()['profit']);

        foreach ($report->breakdowns($this->filters()) as $breakdown) {
            $keys = collect($breakdown->columns)->map(fn (ReportColumn $column): string => $column->key);
            $this->assertFalse($keys->contains('profit'), $breakdown->key);
        }

        $products = collect($report->breakdowns($this->filters()))->firstWhere('key', 'products');
        $this->assertNull(collect($products->columns)->firstWhere('key', 'cost'));
        $this->assertNull($products->rows[0]['cost']);
    }

    public function test_the_purchasing_reports_need_the_purchasing_permission(): void
    {
        $reports = [new PurchasesReport, new SupplierDuesReport, new SupplierAccountReport, new SupplierAccountsReport];

        $this->actingAs(User::factory()->create(['role' => 'sales_staff']));

        foreach ($reports as $report) {
            $this->assertFalse($report->canAccess(), $report->key());
        }

        $this->actingAs(User::factory()->create(['role' => 'manager']));

        foreach ($reports as $report) {
            $this->assertTrue($report->canAccess(), $report->key());
        }
    }

    public function test_another_company_never_leaks_in(): void
    {
        $this->seedPurchases();
        Supplier::query()->create(['name' => 'Own Due', 'opening_balance' => 700, 'is_active' => true]);

        $other = Company::query()->create([
            'name' => 'Other Company', 'slug' => 'other-company', 'invoice_prefix' => 'OTH',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);

        app(CompanyContext::class)->within($other, function (): void {
            $supplier = Supplier::query()->create(['name' => 'Other Supplier', 'opening_balance' => 9999, 'is_active' => true]);
            $product = $this->product('Other Product', 500);
            $this->purchase('PUR-OTHER', Purchase::STATUS_CHINA_PORT_SHIPPED, [[$product, 100, 100]], ['supplier_id' => $supplier->id]);
        });

        $metrics = $this->metrics(new PurchasesReport, $this->filters());
        $this->assertSame(2725.0, $metrics['purchases']);
        $this->assertSame(1625.0, $metrics['on_the_way']);
        $this->assertNotContains('PUR-OTHER', collect((new PurchasesReport)->rows($this->filters('open')))->pluck('purchase'));

        $dues = new SupplierDuesReport;
        $this->assertSame(700.0, $this->metrics($dues, $this->filters())['payable']);
        $this->assertSame(['Own Due'], collect($dues->rows($this->filters()))->pluck('supplier')->all());
    }

    public function test_the_supplier_due_report_shows_the_total_and_the_biggest(): void
    {
        Supplier::query()->create(['name' => 'Big Due', 'opening_balance' => 1500, 'is_active' => true]);
        Supplier::query()->create(['name' => 'Small Due', 'opening_balance' => 500, 'is_active' => true]);
        $report = new SupplierDuesReport;

        $metrics = $this->metrics($report, $this->filters());
        $this->assertSame(2000.0, $metrics['payable']);
        $this->assertSame(2, $metrics['suppliers']);
        $this->assertSame(1500.0, $metrics['biggest']);

        $biggest = $report->breakdowns($this->filters())[0];
        $this->assertSame(['Big Due', 'Small Due'], array_column($biggest->rows, 'supplier'));
        $this->assertSame('payable', $biggest->bar);
    }

    public function test_the_supplier_account_cards_come_from_the_statement(): void
    {
        $account = Account::query()->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => 100000, 'is_active' => true]);
        $receipt = PurchaseReceipt::query()->create(['supplier_id' => $this->supplier->id, 'received_on' => LocalTime::today()]);
        PurchaseReceiptItem::query()->create([
            'purchase_receipt_id' => $receipt->id, 'product_id' => $this->cutter->id, 'quantity' => 100, 'unit_cost' => 80,
        ]);
        SupplierPayment::query()->create([
            'supplier_id' => $this->supplier->id, 'account_id' => $account->id, 'amount' => 3000,
            'payment_date' => LocalTime::today(), 'method' => 'cash', 'for_supplier_account' => true,
        ]);

        $filters = ReportFilters::make(LocalTime::today(), LocalTime::today(), $this->supplier->id);
        $one = new SupplierAccountReport;
        $metrics = $this->metrics($one, $filters);

        $this->assertSame(8000.0, $metrics['value_received']);
        $this->assertSame(3000.0, $metrics['total_given']);
        $this->assertSame(5000.0, $metrics['balance']);
        $this->assertSame([], $one->metrics($this->filters()));

        $all = new SupplierAccountsReport;
        $this->assertSame(5000.0, $this->metrics($all, $this->filters())['balance']);

        $balances = $all->breakdowns($this->filters())[0];
        $this->assertInstanceOf(ReportBreakdown::class, $balances);
        $this->assertSame(5000.0, $balances->rows[0]['balance']);
        $this->assertStringContainsString("supplier_id={$this->supplier->id}", ($balances->columns[0]->link)($balances->rows[0], $this->filters()));
    }

    /** Today: a draft, a shipped purchase with two shipments, a received one and a cancelled one; an old one still in China. */
    private function seedPurchases(): void
    {
        $this->purchase('PUR-DRAFT', Purchase::STATUS_DRAFT, [[$this->cutter, 10, 50]]);
        $this->purchase('PUR-OLD', Purchase::STATUS_CHINA_PURCHASED, [[$this->cutter, 20, 50]], [
            'purchase_date' => LocalTime::now()->subDays(90)->toDateString(),
        ]);

        $shipped = $this->purchase('PUR-SHIPPED', Purchase::STATUS_CHINA_PORT_SHIPPED, [[$this->cutter, 30, 50]], [
            'freight_to_ctg' => 100,
            'custom_costs' => [['label' => 'Warehouse Charge', 'amount' => 25]],
            'paid_amount' => 600,
        ]);

        foreach ([['TRK-1', 'COSCO', 10], ['TRK-2', 'Maersk', 5]] as [$number, $carrier, $days]) {
            Shipment::query()->create([
                'purchase_id' => $shipped->id, 'tracking_number' => $number, 'carrier' => $carrier, 'transport_mode' => 'sea',
                'status' => 'shipped', 'estimated_arrival' => LocalTime::now()->addDays($days)->toDateString(),
            ]);
        }

        $this->purchase('PUR-RECEIVED', Purchase::STATUS_RECEIVED, [[$this->cutter, 10, 50, 1, 1], [$this->blade, 5, 20]], ['paid_amount' => 600]);
        $this->purchase('PUR-CANCELLED', Purchase::STATUS_CANCELLED, [[$this->cutter, 100, 50]]);
    }

    /**
     * @param  array<int, array{0: Product, 1: int, 2: int, 3?: int, 4?: int}>  $lines  product, pieces, unit cost, short, damaged
     * @param  array<string, mixed>  $attributes
     */
    private function purchase(string $number, string $status, array $lines, array $attributes = []): Purchase
    {
        $purchase = Purchase::query()->create([
            'purchase_number' => $number,
            'supplier_id' => $this->supplier->id,
            'purchase_date' => LocalTime::today(),
            'status' => $status,
            ...$attributes,
        ]);

        foreach ($lines as $line) {
            PurchaseItem::query()->create([
                'purchase_id' => $purchase->id,
                'product_id' => $line[0]->id,
                'quantity' => $line[1],
                'unit_cost' => $line[2],
                'short_quantity' => $line[3] ?? 0,
                'damaged_quantity' => $line[4] ?? 0,
            ]);
        }

        return $purchase->refresh();
    }

    private function product(string $name, float $price): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'purchase-report'], ['name' => 'Purchase Report']);

        return Product::query()->create([
            'name' => $name,
            'sku' => 'SKU-'.strtoupper(str_replace(' ', '-', $name)),
            'unit' => 'pcs',
            'cost_price' => 50,
            'sale_price' => $price > 0 ? $price : null,
            'price' => $price,
            'stock' => 0,
            'reorder_level' => 0,
            'is_active' => true,
            'category_id' => $category->id,
        ]);
    }

    private function filters(?string $view = null): ReportFilters
    {
        return ReportFilters::make(LocalTime::today(), LocalTime::today(), view: $view);
    }

    /** @return array<string, float|int|null> */
    private function metrics(ReportDefinition $report, ReportFilters $filters): array
    {
        return collect($report->metrics($filters))
            ->mapWithKeys(fn (ReportMetric $metric): array => [$metric->key => $metric->value])
            ->all();
    }
}
