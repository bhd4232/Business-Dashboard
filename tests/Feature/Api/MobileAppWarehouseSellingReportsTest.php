<?php

namespace Tests\Feature\Api;

use App\Ims\Warehouse\SellingFigures;
use App\Models\Account;
use App\Models\Company;
use App\Models\Customer;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ResellerCommission;
use App\Models\TransactionLedger;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\CustomerDueAlertService;
use App\Services\ReportService;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Warehouse → Selling, second part (owner 2026-12-24, docs/mobile-app/SELLING-PLAN.md §7):
 * profit as the ERP's Profit report adds it up, money collected, the days before, cancelled and
 * returned, customers and dues, each reseller, one product's selling, and the report files.
 */
class MobileAppWarehouseSellingReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_the_selling_center_adds_profit_collected_the_days_before_and_lost_orders_as_the_erp_does(): void
    {
        $alpha = $this->company('Alpha');
        $token = $this->tokenFor($this->costManagerOf($alpha));
        $today = LocalTime::today();
        $yesterday = LocalTime::now()->subDay()->toDateString();

        $fan = $this->order($alpha, 'Fan', 2, 1500, Order::STATUS_CONFIRMED, $today);
        $this->order($alpha, 'Lamp', 1, 1000, Order::STATUS_COMPLETED, $today, unitCost: null);
        $this->order($alpha, 'Fan', 1, 1500, Order::STATUS_COMPLETED, $yesterday);
        $this->order($alpha, 'Fan', 1, 1500, Order::STATUS_CANCELLED, $today);
        $this->order($alpha, 'Lamp', 2, 1000, Order::STATUS_REFUNDED, $today);

        app(CompanyContext::class)->within($alpha, function () use ($alpha, $fan, $today): void {
            // The order's own money besides its products: delivery charge, discount and a courier cost.
            Order::query()->whereKey($fan->id)->update(['shipping_fee' => 100, 'discount' => 50]);
            OrderCost::query()->create(['company_id' => $alpha->id, 'order_id' => $fan->id, 'cost_head' => 'courier', 'amount' => 80]);

            $account = Account::query()->create(['name' => 'Cash', 'type' => 'cash', 'opening_balance' => 0]);
            TransactionLedger::query()->create([
                'company_id' => $alpha->id, 'account_id' => $account->id, 'type' => 'customer_payment',
                'direction' => 'in', 'amount' => 700, 'transaction_date' => $today,
            ]);
        });

        // Same profit as the ERP's Profit report for the same days.
        [$erpProfit, $erpDue, $erpDueCount] = app(CompanyContext::class)->within($alpha, function (): array {
            [, $from, $to] = SellingFigures::range('today');

            return [
                round((float) app(ReportService::class)->profit($from, $to)->sum('profit'), 2),
                app(CustomerDueAlertService::class)->totalDue(),
                app(CustomerDueAlertService::class)->count(),
            ];
        });
        // Fan: 2 × (1500 − 500) + 100 delivery − 50 discount − 80 courier; Lamp: 1000 − its product's 500.
        $this->assertEqualsWithDelta(2470.0, $erpProfit, 0.001);

        $response = $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}&period=today", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('totals.sales', '4000.00')
            ->assertJsonPath('totals.profit', number_format($erpProfit, 2, '.', ''))
            ->assertJsonPath('totals.collected', '700.00')
            ->assertJsonPath('previous.sales', '1500.00')
            ->assertJsonPath('previous.from', $yesterday)
            ->assertJsonPath('previous.change_percent', 166.7)
            ->assertJsonPath('cancelled.orders', 1)
            ->assertJsonPath('cancelled.amount', '1500.00')
            ->assertJsonPath('returned.orders', 1)
            ->assertJsonPath('returned.amount', '2000.00')
            ->assertJsonPath('customer_due.total', number_format($erpDue, 2, '.', ''))
            ->assertJsonPath('customer_due.count', $erpDueCount)
            ->assertJsonPath('products.0.name', 'Fan')
            ->assertJsonPath('products.0.profit', '2000.00')
            ->assertJsonPath('products.1.name', 'Lamp')
            ->assertJsonPath('products.1.profit', '500.00')
            ->assertJsonCount(2, 'customers')
            ->assertJsonPath('customers.0.sales', '3000.00')
            ->assertJsonPath('can.export', true);
        $this->assertSame(61.8, $response->json('totals.margin_percent'));

        // The cancelled and returned orders open from the Selling Center.
        $this->getJson("/api/v1/app/office/orders?company_id={$alpha->id}&period=today&status=returned", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('counts.cancelled', 1)
            ->assertJsonPath('counts.returned', 1)
            ->assertJsonCount(1, 'items');
    }

    public function test_the_days_before_are_the_same_length(): void
    {
        $now = LocalTime::now();

        [, $from, $to] = SellingFigures::range('week');
        [$pFrom, $pTo] = SellingFigures::previousRange('week', $from, $to);
        $this->assertSame($now->copy()->subDays(13)->toDateString(), $pFrom->toDateString());
        $this->assertSame($now->copy()->subDays(7)->toDateString(), $pTo->toDateString());

        [, $from, $to] = SellingFigures::range('month');
        [$pFrom, $pTo] = SellingFigures::previousRange('month', $from, $to);
        $this->assertSame($now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $pFrom->toDateString());
        $this->assertTrue($pTo->lte($now->copy()->subMonthNoOverflow()->endOfMonth()));
    }

    public function test_one_products_selling_and_finding_a_product_that_did_not_sell(): void
    {
        $alpha = $this->company('Alpha');
        $beta = $this->company('Beta');
        $token = $this->tokenFor($this->staffOf($alpha, 'sales_staff'));
        $today = LocalTime::today();

        $this->order($alpha, 'Rice Cooker', 2, 1200, Order::STATUS_CONFIRMED, $today);
        $this->order($alpha, 'Rice Cooker', 1, 1500, Order::STATUS_COMPLETED, $today);
        $this->order($alpha, 'Rice Cooker', 5, 1000, Order::STATUS_DRAFT, $today);
        $kettle = app(CompanyContext::class)->within($alpha, fn (): Product => $this->product($alpha, 'Kettle', 900));
        $other = $this->order($beta, 'Rice Cooker', 1, 1000, Order::STATUS_CONFIRMED, $today);

        $rows = $this->getJson("/api/v1/app/office/warehouse/selling/products?company_id={$alpha->id}&period=today", $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.name', 'Rice Cooker')
            ->assertJsonPath('items.0.quantity', 3)
            ->assertJsonPath('items.0.orders', 2)
            ->assertJsonPath('items.0.revenue', '3900.00');

        // "Did my kettle sell?" — it is found, at nought.
        $this->getJson("/api/v1/app/office/warehouse/selling/products?company_id={$alpha->id}&period=today&q=kett", $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.product_id', $kettle->id)
            ->assertJsonPath('items.0.sold', false)
            ->assertJsonPath('items.0.quantity', 0);

        $productId = $rows->json('items.0.product_id');
        $this->getJson("/api/v1/app/office/warehouse/selling/products/{$productId}?company_id={$alpha->id}&period=today", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('product.name', 'Rice Cooker')
            ->assertJsonPath('product.last_sold', $today)
            ->assertJsonPath('totals.quantity', 3)
            ->assertJsonPath('totals.revenue', '3900.00')
            // Sales staff do not see cost prices: no cost or profit (the cost-price people do, below).
            ->assertJsonPath('totals.profit', null)
            ->assertJsonPath('totals.cost', null)
            ->assertJsonPath('can.cost_price', false)
            ->assertJsonPath('totals.average_price', '1300.00')
            ->assertJsonPath('totals.lowest_price', '1200.00')
            ->assertJsonPath('totals.highest_price', '1500.00')
            ->assertJsonPath('sources.0.source', Order::SOURCE_ADMIN)
            ->assertJsonPath('sources.0.quantity', 3)
            ->assertJsonCount(2, 'recent')
            ->assertJsonPath('recent.0.company_id', $alpha->id)
            ->assertJsonPath('trend.points.0.quantity', 3)
            ->assertJsonPath('can.orders', true);
        $this->getJson("/api/v1/app/office/warehouse/selling/products/{$productId}?company_id={$alpha->id}&period=today", $this->bearer($this->tokenFor($this->costManagerOf($alpha))))
            ->assertOk()
            ->assertJsonPath('totals.profit', '2400.00')
            ->assertJsonPath('can.cost_price', true);

        // Another company's product is never reachable.
        $betaProduct = app(CompanyContext::class)->within($beta, fn (): int => (int) OrderItem::query()->where('order_id', $other->id)->value('product_id'));
        $this->getJson("/api/v1/app/office/warehouse/selling/products/{$betaProduct}?company_id={$alpha->id}", $this->bearer($token))->assertNotFound();
        $this->getJson("/api/v1/app/office/warehouse/selling/products?company_id={$beta->id}", $this->bearer($token))->assertNotFound();
    }

    public function test_dues_resellers_and_report_files_follow_the_erps_permissions(): void
    {
        $alpha = $this->company('Alpha');
        $alpha->forceFill(['reseller_module_enabled' => true])->save();
        $manager = $this->tokenFor($this->staffOf($alpha, 'manager'));
        $sales = $this->tokenFor($this->staffOf($alpha, 'sales_staff'));
        $inventory = $this->tokenFor($this->staffOf($alpha, 'inventory_staff'));
        $today = LocalTime::today();

        $order = $this->order($alpha, 'Fan', 2, 1500, Order::STATUS_CONFIRMED, $today);
        app(CompanyContext::class)->within($alpha, function () use ($alpha, $order): void {
            $reseller = Customer::query()->create([
                'company_id' => $alpha->id, 'name' => 'Shop Owner', 'phone' => '01900000777',
                'reseller_status' => 'approved', 'business_name' => 'Owner Shop', 'is_active' => true,
            ]);
            Order::query()->whereKey($order->id)->update(['reseller_customer_id' => $reseller->id]);
            // The reseller's sale and profit live in the commission ledger, as on the web report.
            ResellerCommission::query()->create([
                'company_id' => $alpha->id, 'order_id' => $order->id, 'customer_id' => $reseller->id,
                'sales_amount' => 3000, 'base_amount' => 2400, 'amount' => 600, 'status' => ResellerCommission::STATUS_PENDING,
            ]);
            Customer::query()->whereKey($order->customer_id)->update(['current_balance' => 900]);
        });

        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}&period=today", $this->bearer($manager))
            ->assertOk()
            ->assertJsonPath('can.resellers', true)
            ->assertJsonPath('resellers.0.orders', 1)
            ->assertJsonPath('resellers.0.name', 'Owner Shop')
            ->assertJsonPath('resellers.0.sales', '3000.00')
            ->assertJsonPath('resellers.0.profit', '600.00');

        $this->getJson("/api/v1/app/office/warehouse/selling/dues?company_id={$alpha->id}", $this->bearer($manager))
            ->assertOk()
            ->assertJsonPath('items.0.customer_id', $order->customer_id)
            ->assertJsonPath('items.0.due', '900.00')
            ->assertJsonPath('can.customers', true);

        // The ERP's own files: PDF and Excel, for someone who may export reports.
        $pdf = $this->get("/api/v1/app/office/warehouse/selling/report/sales?company_id={$alpha->id}&period=today&format=pdf", $this->bearer($manager))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        // The file holds this company's orders only, though it is written after the request's company is let go.
        $beta = $this->company('Beta');
        $betaOrder = $this->order($beta, 'Fan', 1, 1500, Order::STATUS_CONFIRMED, $today);
        $xlsx = $this->get("/api/v1/app/office/warehouse/selling/report/sales?company_id={$alpha->id}&period=today&format=xlsx", $this->bearer($manager))
            ->assertOk();
        $this->assertStringStartsWith('PK', (string) $xlsx->getContent());
        $sheet = $this->sheetText((string) $xlsx->getContent());
        $this->assertStringContainsString((string) $order->order_number, $sheet);
        $this->assertStringNotContainsString((string) $betaOrder->order_number, $sheet);

        // The Profit report is all cost figures: refused without "see cost price", as on the web.
        $this->get("/api/v1/app/office/warehouse/selling/report/profit?company_id={$alpha->id}&period=today&format=xlsx", $this->bearer($manager))->assertForbidden();
        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}&period=today", $this->bearer($manager))
            ->assertOk()
            ->assertJsonPath('can.cost_price', false)
            ->assertJsonPath('totals.profit', null)
            ->assertJsonPath('totals.margin_percent', null)
            ->assertJsonPath('products.0.profit', null)
            ->assertJsonPath('attention.loss', []);
        $costManager = $this->tokenFor($this->costManagerOf($alpha));
        $this->get("/api/v1/app/office/warehouse/selling/report/profit?company_id={$alpha->id}&period=today&format=xlsx", $this->bearer($costManager))->assertOk();
        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}&period=today", $this->bearer($costManager))
            ->assertOk()
            ->assertJsonPath('can.cost_price', true);

        $this->get("/api/v1/app/office/warehouse/selling/report/customer-dues?company_id={$alpha->id}&format=pdf", $this->bearer($manager))->assertOk();

        // Sales staff see the figures but may not export; the stock staff see no resellers and open no customers.
        $this->getJson("/api/v1/app/office/warehouse/selling/report/sales?company_id={$alpha->id}", $this->bearer($sales))->assertForbidden();
        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}", $this->bearer($sales))
            ->assertOk()
            ->assertJsonPath('can.export', false);
        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}", $this->bearer($inventory))
            ->assertOk()
            ->assertJsonPath('resellers', null)
            ->assertJsonPath('can.resellers', false);
        $this->getJson("/api/v1/app/office/warehouse/selling/dues?company_id={$alpha->id}", $this->bearer($inventory))
            ->assertOk()
            ->assertJsonPath('can.customers', false);
    }

    public function test_what_wants_the_bosss_eye_sorting_and_one_product_against_the_days_before(): void
    {
        $alpha = $this->company('Alpha');
        $token = $this->tokenFor($this->costManagerOf($alpha));
        $today = LocalTime::today();
        $yesterday = LocalTime::now()->subDay()->toDateString();

        $fan = $this->order($alpha, 'Fan', 2, 1500, Order::STATUS_CONFIRMED, $today);
        $this->order($alpha, 'Fan', 1, 1500, Order::STATUS_COMPLETED, $yesterday);
        // Sold for less than it cost: 3 × (400 − 500).
        $this->order($alpha, 'Lamp', 3, 400, Order::STATUS_CONFIRMED, $today);
        $this->order($alpha, 'Bulb', 5, 550, Order::STATUS_CONFIRMED, $today);

        [$fanId, $lampId] = app(CompanyContext::class)->within($alpha, function (): array {
            // The lamp is at its low-stock level; the fan is not.
            Product::query()->where('name', 'Lamp')->update(['reorder_level' => 100]);

            return [(int) Product::query()->where('name', 'Fan')->value('id'), (int) Product::query()->where('name', 'Lamp')->value('id')];
        });

        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}&period=today", $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'attention.loss')
            ->assertJsonPath('attention.loss.0.product_id', $lampId)
            ->assertJsonPath('attention.loss.0.profit', '-300.00')
            ->assertJsonCount(1, 'attention.low_stock')
            ->assertJsonPath('attention.low_stock.0.product_id', $lampId)
            ->assertJsonPath('attention.low_stock.0.reorder_level', 100);

        // Most pieces, most money, most profit.
        $products = "/api/v1/app/office/warehouse/selling/products?company_id={$alpha->id}&period=today";
        $this->getJson($products, $this->bearer($token))->assertJsonPath('sort', 'quantity')->assertJsonPath('items.0.name', 'Bulb');
        $this->getJson($products.'&sort=revenue', $this->bearer($token))->assertJsonPath('items.0.name', 'Fan');
        $this->getJson($products.'&sort=profit', $this->bearer($token))
            ->assertJsonPath('items.0.name', 'Fan')
            ->assertJsonPath('items.2.name', 'Lamp');
        $this->getJson($products.'&sort=nonsense', $this->bearer($token))->assertJsonPath('sort', 'quantity');

        $this->getJson("/api/v1/app/office/warehouse/selling/products/{$fanId}?company_id={$alpha->id}&period=today", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('product.low_stock', false)
            ->assertJsonPath('previous.from', $yesterday)
            ->assertJsonPath('previous.quantity', 1)
            ->assertJsonPath('previous.revenue', '1500.00')
            ->assertJsonPath('previous.change_percent', 100);
        $this->getJson("/api/v1/app/office/warehouse/selling/products/{$lampId}?company_id={$alpha->id}&period=today", $this->bearer($token))
            ->assertJsonPath('product.low_stock', true)
            ->assertJsonPath('previous.change_percent', null);
        $this->assertNotNull($fan);
    }

    /** Every text of an .xlsx file (its shared strings and sheets). */
    private function sheetText(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $bytes);
        $zip = new \ZipArchive;
        $zip->open($path);
        $text = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_starts_with($name, 'xl/')) {
                $text .= (string) $zip->getFromIndex($i);
            }
        }
        $zip->close();
        unlink($path);

        return $text;
    }

    private function company(string $name): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => strtolower($name).'-'.uniqid(),
            'currency' => 'BDT',
            'is_active' => true,
        ]);
    }

    /** A manager whose role was also given "Inventory: See product cost price" (no built-in role has it). */
    private function costManagerOf(Company $company): User
    {
        if (! UserRole::query()->where('slug', 'manager_cost')->exists()) {
            UserRole::query()->create([
                'name' => 'Manager with cost prices', 'slug' => 'manager_cost', 'is_active' => true,
                'permissions' => [...User::ROLE_PERMISSIONS['manager'], 'inventory.view_cost_price'],
            ]);
        }

        return $this->staffOf($company, 'manager_cost');
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->id => ['role' => $role, 'is_default' => true]]);

        return $user;
    }

    private function tokenFor(User $owner): string
    {
        [, $plain] = MobileAppToken::issue($owner, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function product(Company $company, string $name, float $price): Product
    {
        $product = Product::query()->firstOrCreate(['name' => $name], [
            'company_id' => $company->id,
            'sku' => strtoupper(substr($name, 0, 2)).'-'.uniqid(),
            'cost_price' => 500,
            'price' => $price,
            'sale_price' => $price,
            'stock' => 0,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'status' => Product::STATUS_AVAILABLE,
            'is_active' => true,
        ]);
        if ((int) $product->stock < 100) {
            $product->setStockFromProductForm(100);
        }

        return $product;
    }

    private function order(Company $company, string $productName, int $qty, float $unitPrice, string $status, string $date, ?float $unitCost = 500): Order
    {
        return app(CompanyContext::class)->within($company, function () use ($company, $productName, $qty, $unitPrice, $status, $date, $unitCost): Order {
            $customer = Customer::query()->create([
                'company_id' => $company->id,
                'name' => 'Customer '.uniqid(),
                'phone' => '017'.random_int(10000000, 99999999),
                'address' => 'Dhaka',
                'is_active' => true,
            ]);
            $product = $this->product($company, $productName, $unitPrice);

            $order = Order::query()->create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'status' => Order::STATUS_CONFIRMED,
                'source' => Order::SOURCE_ADMIN,
                'delivery_method' => Order::DELIVERY_COURIER,
                'order_date' => $date,
            ]);

            $item = OrderItem::query()->create([
                'company_id' => $company->id,
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'unit_cost' => $unitCost ?? 500,
            ]);
            if ($unitCost === null) {
                // An older line saved without its buying price: the product's cost price counts.
                OrderItem::query()->whereKey($item->id)->update(['unit_cost' => null]);
            }

            if ($status !== Order::STATUS_CONFIRMED) {
                Order::query()->whereKey($order->id)->update(['status' => $status]);
            }

            return $order->fresh();
        });
    }
}
