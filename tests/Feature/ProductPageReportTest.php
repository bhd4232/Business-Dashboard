<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\Products\Widgets\ProductReportPanel;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Reports\Definitions\ProductReport;
use App\Reports\Figures\ProductHistory;
use App\Reports\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

class ProductPageReportTest extends TestCase
{
    use InDefaultCompany;
    use RefreshDatabase;

    public function test_the_product_page_shows_the_report_of_all_time(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();

        Livewire::test(ViewProduct::class, ['record' => $product->getKey()])
            ->assertSeeLivewire(ProductReportPanel::class);

        Livewire::test(ProductReportPanel::class, ['record' => $product])
            ->assertSee('Sales summary')
            ->assertSee('Latest 10 orders')
            ->assertSee('INV-H-1')
            // Twelve orders, ten of them shown: the two oldest are left out.
            ->assertDontSee('INV-H-11')
            ->assertSee('Purchases of this product')
            ->assertSee('PO-H-1')
            ->assertSee('PO-H-2')
            ->assertSee('Who bought it')
            ->assertDontSee('PO-H-OTHER')
            ->assertSee('admin/reports/export/product/pdf', false)
            ->assertSee('admin/reports/export/product/xlsx', false)
            ->assertSee('admin/reports/export/product?', false);
    }

    public function test_all_time_starts_at_the_first_order_or_purchase_of_the_product(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();

        $period = ProductHistory::allTime($product->getKey());

        $this->assertSame('2026-01-05', $period['from'], 'The first purchase is older than the first order.');
        $this->assertGreaterThanOrEqual('2026-03-12', $period['to']);

        $lonely = Product::query()->create(['name' => 'Never sold', 'sku' => 'NEVER', 'price' => 1]);
        $today = ProductHistory::allTime($lonely->getKey());
        $this->assertSame($today['from'], $today['to']);
    }

    public function test_purchases_count_what_came_and_what_is_coming(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();

        $breakdown = ProductHistory::purchases($product->getKey(), now()->setDate(2026, 1, 1), now()->setDate(2026, 12, 31));
        $rows = collect($breakdown->rows)->keyBy('number');

        $this->assertSame(['PO-H-2', 'PO-H-1'], collect($breakdown->rows)->pluck('number')->all());
        $this->assertSame(10, $rows['PO-H-1']['received']);
        $this->assertNull($rows['PO-H-1']['coming']);
        $this->assertSame(6, $rows['PO-H-2']['coming']);
        $this->assertNull($rows['PO-H-2']['received']);
        $this->assertEquals(40, $rows['PO-H-1']['unit_cost']);
        $this->assertEquals(400, $rows['PO-H-1']['amount']);
        $this->assertSame(6, ProductHistory::comingPieces($product->getKey()));

        $metrics = collect((new ProductReport)->metrics(ReportFilters::make('2026-01-01', '2026-12-31', productId: $product->getKey())))->keyBy('key');
        $this->assertSame(6, $metrics['coming']->value);
    }

    public function test_the_period_buttons_change_the_figures_and_the_files(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();

        $this->travelTo('2026-03-12 12:00:00');

        $panel = Livewire::test(ProductReportPanel::class, ['record' => $product])
            ->call('setPeriod', 'today')
            ->assertSet('period', 'today')
            ->assertSee('date_from=2026-03-12', false);

        $panel->call('setPeriod', 'nonsense')->assertSet('period', ProductReportPanel::ALL_TIME)
            ->assertSee('date_from=2026-01-05', false);
    }

    public function test_cost_and_purchases_follow_the_persons_permissions(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'sales_staff']));
        [$product] = $this->scenario();

        Livewire::test(ProductReportPanel::class, ['record' => $product])
            ->assertSee('Latest 10 orders')
            ->assertDontSee('Purchases of this product')
            ->assertDontSee('PO-H-1')
            ->assertDontSee('Pieces coming')
            ->assertDontSee('Product cost')
            ->assertDontSee('Profit')
            ->assertDontSee('Stock value')
            // Sales staff see reports but may not take them away as files.
            ->assertDontSee('admin/reports/export', false);
    }

    public function test_a_long_list_of_customers_is_cut_short_and_still_adds_up(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();

        foreach (range(1, 17) as $number) {
            $customer = Customer::query()->create(['name' => 'Buyer '.$number, 'phone' => '018000000'.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
            $order = Order::query()->create([
                'customer_id' => $customer->getKey(), 'order_number' => 'INV-B-'.$number,
                'order_date' => '2026-03-01', 'status' => Order::STATUS_COMPLETED,
            ]);
            OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $product->getKey(), 'quantity' => 2, 'unit_price' => 100, 'unit_cost' => 40]);
        }

        // Eighteen customers: fifteen by name, three in one line.
        Livewire::test(ProductReportPanel::class, ['record' => $product])->assertSee('Other customers (3)');

        $breakdown = collect((new ProductReport)->breakdowns(ReportFilters::make('2026-01-01', '2026-12-31', productId: $product->getKey())))
            ->firstWhere('key', 'buyers');
        $units = collect($breakdown->rows)->sum('units');
        $breakdown->top(15, fn (int $others): string => 'Rest '.$others);

        $this->assertCount(16, $breakdown->rows);
        $this->assertSame('Rest 3', $breakdown->rows[15]['name']);
        $this->assertEquals($units, collect($breakdown->rows)->sum('units'));
    }

    public function test_the_stock_check_names_the_orders_that_never_left_stock_and_likely_duplicates(): void
    {
        $this->actingAs(User::factory()->create());
        [$product] = $this->scenario();
        $customer = Customer::query()->create(['name' => 'Twice', 'phone' => '01700000009']);

        // One sale of 7, copied in from Nuport (stock untouched) and also entered here two days later.
        foreach ([['SO-77', '2026-02-10', Order::SOURCE_NUPORT_IMPORT], ['INV-T-2', '2026-02-12', Order::SOURCE_ADMIN]] as [$number, $date, $source]) {
            $order = Order::query()->create([
                'customer_id' => $customer->getKey(), 'order_number' => $number, 'order_date' => $date,
                'status' => Order::STATUS_COMPLETED, 'source' => $source,
            ]);
            OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $product->getKey(), 'quantity' => 7, 'unit_price' => 100, 'unit_cost' => 40]);
        }

        $product->refresh();
        $tables = collect((new ProductReport)->breakdowns(ReportFilters::make('2026-01-01', '2026-12-31', productId: $product->getKey())))->keyBy('key');

        // 100 in, 12 single pieces and 7 out.
        $this->assertSame(81, (int) $product->stock);
        $this->assertSame(81, collect($tables['stock_history']->rows)->sum('units'));

        $this->assertSame(26, collect($tables['stock_sources']->rows)->sum('units'));
        $this->assertSame(19, collect($tables['stock_sources']->rows)->sum('taken'));
        $this->assertSame(7, collect($tables['stock_sources']->rows)->sum('missing'));

        $this->assertSame(['SO-77'], collect($tables['stock_missing']->rows)->pluck('invoice')->all());
        $this->assertSame([['INV-T-2', 'SO-77']], collect($tables['stock_duplicates']->rows)->map(fn (array $row): array => [$row['invoice'], $row['twin']])->all());

        Livewire::test(ProductReportPanel::class, ['record' => $product])
            ->assertSee('Units sold and stock taken out')
            ->assertSee('Orders not taken out of stock')
            ->assertSee('Orders that may be entered twice')
            ->assertSee('SO-77');
    }

    /** @return array{0: Product} twelve orders of one product, and three purchases (one of another product) */
    private function scenario(): array
    {
        $product = Product::query()->create(['name' => 'History lamp', 'sku' => 'HL-1', 'cost_price' => 40, 'selling_price' => 100, 'price' => 100, 'sale_price' => 100, 'stock' => 100]);
        $other = Product::query()->create(['name' => 'Other thing', 'sku' => 'OT-1', 'price' => 1]);
        // Stock is what the movements add up to: a completed order needs some to take.
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 100]);
        $customer = Customer::query()->create(['name' => 'Rafi', 'phone' => '01700000001']);

        foreach (range(1, 12) as $number) {
            $order = Order::query()->create([
                'customer_id' => $customer->getKey(),
                'order_number' => 'INV-H-'.$number,
                // INV-H-1 is the newest; 11 and 12 are the oldest.
                'order_date' => now()->setDate(2026, 3, 13)->subDays($number)->toDateString(),
                'status' => Order::STATUS_COMPLETED,
            ]);
            OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $product->getKey(), 'quantity' => 1, 'unit_price' => 100, 'unit_cost' => 40]);
        }

        $supplier = Supplier::query()->create(['name' => 'Lamp factory']);

        foreach ([
            ['PO-H-1', '2026-01-05', Purchase::STATUS_RECEIVED, $product, 10],
            ['PO-H-2', '2026-02-01', Purchase::STATUS_CHINA_PURCHASED, $product, 6],
            ['PO-H-OTHER', '2026-02-02', Purchase::STATUS_DRAFT, $other, 3],
        ] as [$number, $date, $status, $bought, $quantity]) {
            $purchase = Purchase::query()->create([
                'supplier_id' => $supplier->getKey(),
                'purchase_number' => $number,
                'purchase_date' => $date,
                'status' => Purchase::STATUS_DRAFT,
            ]);
            PurchaseItem::query()->create(['purchase_id' => $purchase->getKey(), 'product_id' => $bought->getKey(), 'quantity' => $quantity, 'unit_cost' => 40]);
            $purchase->forceFill(['status' => $status])->saveQuietly();
        }

        return [$product];
    }
}
