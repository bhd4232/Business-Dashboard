<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerCommission;
use App\Models\StockMovement;
use App\Models\User;
use App\Reports\DatePresets;
use App\Reports\Definitions\ProductReport;
use App\Reports\Definitions\ProductSalesReport;
use App\Reports\Definitions\ProfitReport;
use App\Reports\Figures\SalesFigures;
use App\Reports\ReportFilters;
use App\Reports\ReportMetric;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

class ProductReportTest extends TestCase
{
    use InDefaultCompany;
    use RefreshDatabase;

    private const FROM = '2026-06-01';

    private const TO = '2026-06-30';

    public function test_it_asks_for_a_product_until_one_is_chosen(): void
    {
        $this->actingAs(User::factory()->create());

        $report = new ProductReport;
        $filters = $this->filters();

        $this->assertTrue($report->usesProduct());
        $this->assertNotNull($report->notice($filters));
        $this->assertSame([], collect($report->rows($filters))->all());
        $this->assertSame([], $report->metrics($filters));
        $this->assertSame([], $report->charts($filters));
        $this->assertSame([], $report->breakdowns($filters));
        $this->assertNotEmpty($report->columns($filters));
        $this->assertNotNull($report->notice($this->filters(999999)), 'A product that does not exist is not reported on.');
    }

    public function test_one_products_numbers_agree_with_the_orders_it_was_on(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();

        $report = new ProductReport;
        $filters = $this->filters($product->id);
        $metrics = $this->values($report->metrics($filters));

        $this->assertNull($report->notice($filters));
        // Counted: the completed order (3 pieces at 100) and the confirmed one (2 pieces at 90).
        $this->assertEquals(480, $metrics['sales']);
        $this->assertEquals(5, $metrics['units']);
        $this->assertEquals(2, $metrics['orders']);
        $this->assertEquals(2, $metrics['customers']);
        $this->assertEquals(96, $metrics['average_price']);
        // One piece back from the confirmed order, and the whole returned order.
        $this->assertEquals(2, $metrics['returned']);
        // The draft (5) and the confirmed order that is not delivered yet (2).
        $this->assertEquals(7, $metrics['pending']);
        $this->assertEquals($product->fresh()->stock, $metrics['stock']);
        $this->assertEquals(200, $metrics['cost']);
        $this->assertEquals(280, $metrics['profit']);
        $this->assertEquals(58.3, $metrics['margin']);
        $this->assertEquals($product->fresh()->stock * 40, $metrics['stock_value']);
        $this->assertStringContainsString($product->sku, $report->subject($filters));

        // The same order count and pieces as the Sales report has for these orders.
        $figures = new SalesFigures($filters->from, $filters->to);
        $this->assertEquals($figures->totals()['returned_quantity'], $metrics['returned']);
    }

    public function test_the_detail_rows_follow_the_chosen_view_and_add_up_to_the_cards(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();

        $report = new ProductReport;
        $rows = fn (?string $view) => collect($report->rows($this->filters($product->id, $view)));

        $sales = $rows(null);
        $this->assertSame(['INV-P-1', 'INV-P-2'], $sales->pluck('invoice')->sort()->values()->all());
        $this->assertEquals(5, $sales->sum('quantity'));
        $this->assertEquals(480, $sales->sum('amount'));
        $this->assertEquals(280, $sales->sum('profit'));

        $this->assertSame(['INV-P-1'], $rows('delivered')->pluck('invoice')->all());
        $this->assertSame(['INV-P-2', 'INV-P-3'], $rows('pending')->pluck('invoice')->sort()->values()->all());
        $this->assertSame(['INV-P-2', 'INV-P-4'], $rows('returned')->pluck('invoice')->sort()->values()->all());
        $this->assertCount(5, $rows('all'));
        // An order that is not a sale carries no cost or profit, so the profit column still adds up.
        $this->assertEquals(280, $rows('all')->sum('profit'));
        $this->assertNull($rows('all')->firstWhere('invoice', 'INV-P-5')['profit']);

        $first = $sales->firstWhere('invoice', 'INV-P-1');
        $this->assertSame('Karim', $first['customer']);
        $this->assertSame('01711000001', $first['phone']);
        $this->assertNotNull($first['district']);

        $columns = collect($report->columns($this->filters($product->id)))->pluck('key')->all();
        foreach ($sales as $row) {
            foreach ($columns as $key) {
                $this->assertArrayHasKey($key, $row);
            }
        }
        $this->assertNotContains('variant', $columns, 'A product without variations has no variation column.');
    }

    public function test_the_breakdowns_show_who_bought_it_and_where_it_went(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();

        $report = new ProductReport;
        $breakdowns = collect($report->breakdowns($this->filters($product->id)))->keyBy('key');

        $this->assertNull($breakdowns->get('variants'));
        $buyers = collect($breakdowns['buyers']->rows);
        $this->assertSame(['Karim', 'Rahim'], $buyers->pluck('name')->all());
        $this->assertSame([3, 2], $buyers->pluck('units')->all());
        $this->assertEquals([300, 180], $buyers->pluck('amount')->all());
        $this->assertSame('2026-06-05', $buyers->first()['last_order']);
        $this->assertNotContains('reseller', collect($breakdowns['buyers']->columns)->pluck('key')->all());

        $divisions = collect($breakdowns['division']->rows)->keyBy('name');
        $this->assertEquals(300, $divisions[__('Dhaka')]['amount']);
        $this->assertEquals(180, $divisions[__('Chattogram')]['amount']);
        $this->assertEquals(480, collect($breakdowns['source']->rows)->sum('amount'));

        $charts = collect($report->charts($this->filters($product->id)))->keyBy('key');
        $this->assertEquals(5, array_sum($charts['units_trend']->series[0]['data']));
        $this->assertEquals(480, array_sum($charts['sales_trend']->series[0]['data']));
        $this->assertCount(30, $charts['sales_trend']->labels);
    }

    public function test_a_product_with_variations_is_broken_down_by_variation(): void
    {
        $this->actingAs(User::factory()->create());

        $product = $this->product('Cap', 'CAP-1', 40, 100, ['has_variants' => true]);
        $red = ProductVariant::query()->create(['product_id' => $product->id, 'sku' => 'CAP-RED', 'options' => ['Color' => 'Red'], 'cost_price' => 45, 'sale_price' => 100, 'stock' => 10, 'is_active' => true]);
        ProductVariant::query()->create(['product_id' => $product->id, 'sku' => 'CAP-BLUE', 'options' => ['Color' => 'Blue'], 'cost_price' => 50, 'sale_price' => 100, 'stock' => 4, 'is_active' => true]);
        ProductVariant::query()->create(['product_id' => $product->id, 'sku' => 'CAP-OLD', 'options' => ['Color' => 'Old'], 'cost_price' => 40, 'sale_price' => 100, 'stock' => 7, 'is_active' => false]);
        $this->order('INV-V-1', $this->customer('Karim', '01711000001', 'Mirpur, Dhaka'), 'completed', '2026-06-04', [
            ['product_id' => $product->id, 'product_variant_id' => $red->id, 'variant_label' => 'Color: Red', 'quantity' => 2, 'unit_price' => 100],
        ]);

        $report = new ProductReport;
        $filters = $this->filters($product->id);

        $variants = collect(collect($report->breakdowns($filters))->firstWhere('key', 'variants')->rows)->keyBy('name');
        $this->assertSame(2, $variants['Color: Red']['units']);
        $this->assertSame(0, $variants['Color: Blue']['units'], 'A variation that sold nothing is listed too.');
        $this->assertSame('Color: Red', collect($report->rows($filters))->first()['variant']);
        $this->assertContains('variant', collect($report->columns($filters))->pluck('key')->all());

        // Stock value: each variation in use, at its own cost, as the Stock report counts it.
        $expected = ProductVariant::query()->where('product_id', $product->id)->where('is_active', true)->get()->sum(fn (ProductVariant $variant): float => $variant->stock * (float) $variant->cost_price);
        $this->assertEquals($expected, $this->values($report->metrics($filters))['stock_value']);
    }

    public function test_a_person_without_cost_permission_sees_no_cost_or_profit(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'sales_staff']));
        [$product] = $this->scenario();
        $this->assertFalse(User::currentCanSeeCostPrice());

        $report = new ProductReport;
        $filters = $this->filters($product->id);

        $this->assertArrayNotHasKey('cost', $this->values($report->metrics($filters)));
        foreach (['cost', 'profit', 'margin', 'stock_value'] as $key) {
            $this->assertArrayNotHasKey($key, $this->values($report->metrics($filters)));
        }
        $this->assertNotContains('profit', collect($report->columns($filters))->pluck('key')->all());
        $this->assertNull(collect($report->rows($filters))->first()['cost']);
        foreach ($report->breakdowns($filters) as $breakdown) {
            $this->assertNotContains('profit', collect($breakdown->columns)->pluck('key')->all());
            $this->assertNotContains('cost', collect($breakdown->columns)->pluck('key')->all());
        }

        $all = new ProductSalesReport;
        $this->assertNotContains('profit', collect($all->columns($this->filters()))->pluck('key')->all());
        $this->assertNull(collect($all->rows($this->filters()))->first()['cost']);
        $this->assertArrayNotHasKey('profit', $this->values($all->metrics($this->filters())));

        $this->assertFalse((new ProfitReport)->canAccess());
    }

    public function test_another_companys_product_and_sales_stay_out(): void
    {
        $this->actingAs(User::factory()->create());
        $mine = Company::defaultCompany();
        [$product] = $this->scenario();

        $other = Company::query()->create(['name' => 'Other Co', 'slug' => 'other-co', 'invoice_prefix' => 'OC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($other);
        $theirs = $this->product('Foreign Item', 'FOREIGN-1', 10, 500);
        $this->order('OC-1', $this->customer('Outsider', '01799999999', 'Sylhet'), 'completed', '2026-06-05', [
            ['product_id' => $theirs->id, 'quantity' => 4, 'unit_price' => 500],
        ]);
        app(CompanyContext::class)->set($mine);

        $report = new ProductReport;
        $this->assertNotNull($report->notice($this->filters($theirs->id)));
        $this->assertSame([], collect($report->rows($this->filters($theirs->id)))->all());

        $all = new ProductSalesReport;
        $names = collect($all->rows($this->filters()))->pluck('name')->all();
        $this->assertNotContains('Foreign Item', $names);
        $this->assertEquals(480 + 150, collect($all->rows($this->filters()))->sum('sales'));
    }

    public function test_a_product_in_trash_keeps_its_history(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();
        DB::table('products')->where('id', $product->id)->update(['deleted_at' => now()]);

        $report = new ProductReport;
        $filters = $this->filters($product->id);

        $this->assertNull($report->notice($filters));
        $this->assertStringContainsString(__('In Trash'), $report->subject($filters));
        $this->assertEquals(480, $this->values($report->metrics($filters))['sales']);

        $row = collect((new ProductSalesReport)->rows($this->filters()))->firstWhere('product_id', $product->id);
        $this->assertStringContainsString(__('In Trash'), $row['name']);
    }

    public function test_sales_by_product_lists_every_product_sold_with_its_numbers(): void
    {
        $this->actingAs(User::factory()->create());
        [$product, $second] = $this->scenario();

        $report = new ProductSalesReport;
        $filters = $this->filters();
        $rows = collect($report->rows($filters));

        $this->assertSame([$product->id, $second->id], $rows->pluck('product_id')->all(), 'Biggest sales first.');
        $first = $rows->first();
        $this->assertEquals(5, $first['units']);
        $this->assertEquals(2, $first['returned']);
        $this->assertEquals(480, $first['sales']);
        $this->assertEquals(200, $first['cost']);
        $this->assertEquals(280, $first['profit']);
        $this->assertSame('Caps', $first['category']);

        $metrics = $this->values($report->metrics($filters));
        $this->assertEquals(2, $metrics['products']);
        $this->assertEquals(8, $metrics['units']);
        $this->assertEquals(630, $metrics['sales']);
        $this->assertEquals(480, $metrics['best_seller']);

        $category = collect($report->breakdowns($filters)[0]->rows)->firstWhere('name', 'Caps');
        $this->assertEquals(2, $category['products']);
        $this->assertEquals(630, $category['sales']);
        $this->assertSame([$product->name, $second->name], $report->charts($filters)[0]->labels);
    }

    public function test_the_profit_report_takes_the_resellers_commission_and_agrees_with_the_sales_figures(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product('Watch', 'WATCH-1', 40, 100);
        $loser = $this->product('Cable', 'CABLE-1', 60, 50);
        $reseller = $this->customer('Reseller Shop', '01755555555', 'Rajshahi');
        $order = $this->order('INV-R-1', $this->customer('Buyer', '01766666666', 'Khulna'), 'completed', '2026-06-07', [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100, 'reseller_base_price' => 80],
        ], ['reseller_customer_id' => $reseller->id]);
        $this->order('INV-R-2', $this->customer('Cheap', '01788888888', 'Barishal'), 'completed', '2026-06-08', [
            ['product_id' => $loser->id, 'quantity' => 1, 'unit_price' => 50],
        ]);
        $this->assertEquals(40.0, (float) ResellerCommission::query()->where('order_id', $order->id)->value('amount'));

        $report = new ProfitReport;
        $this->assertTrue($report->canAccess());
        $filters = $this->filters();
        $metrics = $this->values($report->metrics($filters));
        $totals = (new SalesFigures($filters->from, $filters->to))->totals();

        $this->assertEquals($totals['revenue'], $metrics['revenue']);
        $this->assertEquals($totals['cost'], $metrics['cost']);
        $this->assertEquals($totals['gross_profit'], $metrics['profit']);
        $this->assertEquals(70, $metrics['profit']);
        $this->assertEquals(70, collect($report->rows($filters))->sum('profit'));

        $breakdowns = collect($report->breakdowns($filters))->keyBy('key');
        $this->assertSame(['Watch'], collect($breakdowns['profitable']->rows)->pluck('name')->all());
        $loss = collect($breakdowns['losses']->rows);
        $this->assertSame(['INV-R-2'], $loss->pluck('invoice')->all());
        $this->assertEquals(-10, $loss->first()['profit']);
    }

    public function test_the_product_list_and_view_page_open_the_products_report(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product('Watch', 'WATCH-1', 40, 100);
        $period = DatePresets::all()['last-30-days'];
        $url = Reports::getUrl(['report_type' => 'product', 'product_id' => $product->id, 'date_from' => $period['from'], 'date_to' => $period['to']]);

        Livewire::test(ListProducts::class)
            ->assertTableActionVisible('salesReport', $product)
            ->assertTableActionHasUrl('salesReport', $url, record: $product);
        Livewire::test(ViewProduct::class, ['record' => $product->getKey()])
            ->assertActionVisible('salesReport')
            ->assertActionHasUrl('salesReport', $url);
    }

    /**
     * Product "Cap" on five June orders (completed, confirmed with one piece back, draft, returned, cancelled) and one
     * in May; product "Bag" on one completed order.
     *
     * @return array{0: Product, 1: Product}
     */
    private function scenario(): array
    {
        $cap = $this->product('Cap', 'CAP-1', 40, 100);
        $bag = $this->product('Bag', 'BAG-1', 20, 50);
        $karim = $this->customer('Karim', '01711000001', 'Mirpur, Dhaka');
        $rahim = $this->customer('Rahim', '01722000002', 'Agrabad, Chattogram');
        $line = fn (int $quantity, float $price, array $more = []): array => ['product_id' => $cap->id, 'quantity' => $quantity, 'unit_price' => $price, ...$more];

        $this->order('INV-P-1', $karim, 'completed', '2026-06-05', [$line(3, 100)]);
        $this->order('INV-P-2', $rahim, 'confirmed', '2026-06-10', [$line(2, 90, ['returned_quantity' => 1])]);
        $this->order('INV-P-3', $karim, 'draft', '2026-06-12', [$line(5, 100)]);
        $this->order('INV-P-4', $rahim, 'returned', '2026-06-15', [$line(1, 100)]);
        $this->order('INV-P-5', $rahim, 'cancelled', '2026-06-16', [$line(7, 100)]);
        $this->order('INV-P-MAY', $karim, 'completed', '2026-05-10', [$line(9, 100)]);
        $this->order('INV-BAG', $karim, 'completed', '2026-06-20', [['product_id' => $bag->id, 'quantity' => 3, 'unit_price' => 50]]);

        return [$cap, $bag];
    }

    /** @param  array<string, mixed>  $more */
    private function product(string $name, string $sku, float $cost, float $price, array $more = []): Product
    {
        $category = Category::query()->firstOrCreate(['slug' => 'caps'], ['name' => 'Caps']);
        $product = Product::query()->create([
            'name' => $name, 'sku' => $sku, 'unit' => 'pcs', 'cost_price' => $cost, 'sale_price' => $price, 'price' => $price,
            'stock' => 100, 'reorder_level' => 2, 'is_active' => true, 'category_id' => $category->id, ...$more,
        ]);
        StockMovement::query()->create([
            'product_id' => $product->id, 'type' => 'opening', 'quantity' => 100,
            'reference_type' => Product::class, 'reference_id' => $product->id, 'note' => 'Opening stock',
        ]);

        return $product;
    }

    private function customer(string $name, string $phone, string $address): Customer
    {
        return Customer::query()->create(['name' => $name, 'phone' => $phone, 'address' => $address, 'is_active' => true]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $more
     */
    private function order(string $number, Customer $customer, string $status, string $date, array $items, array $more = []): Order
    {
        $order = Order::query()->create([
            'order_number' => $number, 'customer_id' => $customer->id, 'order_date' => $date, 'status' => $status, ...$more,
        ]);

        foreach ($items as $item) {
            OrderItem::query()->create(['order_id' => $order->id, ...$item]);
        }

        return $order;
    }

    private function filters(?int $productId = null, ?string $view = null): ReportFilters
    {
        return ReportFilters::make(self::FROM, self::TO, null, $productId, $view);
    }

    /**
     * @param  array<int, ReportMetric>  $metrics
     * @return array<string, float|int|null>
     */
    private function values(array $metrics): array
    {
        return collect($metrics)->mapWithKeys(fn ($metric): array => [$metric->key => $metric->value])->all();
    }
}
