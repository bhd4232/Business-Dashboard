<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Customer;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Warehouse → Selling on the app (owner request 2026-12-24, docs/mobile-app/SELLING-PLAN.md):
 * only counted orders are sales, "where from" is the order's source (a website order by its
 * site), one company at a time, and the orders list opens narrowed the same way.
 */
class MobileAppWarehouseSellingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_selling_counts_only_sales_of_the_chosen_company_by_source_day_and_product(): void
    {
        $alpha = $this->company('Alpha');
        $beta = $this->company('Beta');
        $staff = $this->staffOf([$alpha], 'sales_staff');
        $token = $this->tokenFor($staff);
        $today = LocalTime::today();
        $tenDaysAgo = LocalTime::now()->subDays(10)->toDateString();

        $site = app(CompanyContext::class)->within($alpha, fn (): StorefrontSetting => StorefrontSetting::query()->create([
            'company_id' => $alpha->id, 'site_type' => StorefrontSetting::SITE_BLADE,
        ]));

        $this->order($alpha, 'Fan', 2, 1500, Order::STATUS_CONFIRMED, Order::SOURCE_ADMIN, $today);
        $this->order($alpha, 'Lamp', 1, 1000, Order::STATUS_COMPLETED, Order::SOURCE_STOREFRONT, $today, $site->id);
        $this->order($alpha, 'Lamp', 5, 1000, Order::STATUS_DRAFT, Order::SOURCE_STOREFRONT, $today, $site->id);
        $this->order($alpha, 'Fan', 1, 1500, Order::STATUS_CANCELLED, Order::SOURCE_ADMIN, $today);
        $this->order($alpha, 'Fan', 1, 1500, Order::STATUS_COMPLETED, Order::SOURCE_ADMIN, $tenDaysAgo);
        $this->order($beta, 'Fan', 9, 1500, Order::STATUS_CONFIRMED, Order::SOURCE_ADMIN, $today);

        $today = $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}&period=today", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('company_id', $alpha->id)
            ->assertJsonPath('period', 'today')
            ->assertJsonPath('totals.sales', '4000.00')
            ->assertJsonPath('totals.orders', 2)
            ->assertJsonPath('totals.due', '4000.00')
            ->assertJsonPath('totals.average', '2000.00')
            ->assertJsonCount(2, 'sources')
            ->assertJsonPath('sources.0.source', Order::SOURCE_ADMIN)
            ->assertJsonPath('sources.0.sales', '3000.00')
            ->assertJsonPath('sources.0.share_percent', 75)
            ->assertJsonPath('sources.1.source', Order::SOURCE_STOREFRONT)
            ->assertJsonPath('sources.1.storefront_setting_id', $site->id)
            ->assertJsonPath('trend.unit', 'day')
            ->assertJsonCount(1, 'trend.points')
            ->assertJsonPath('trend.points.0.sales', '4000.00')
            ->assertJsonPath('products.0.name', 'Fan')
            ->assertJsonPath('products.0.quantity', 2)
            ->assertJsonPath('stages.waiting', 1)
            ->assertJsonPath('stages.confirmed', 1)
            ->assertJsonPath('can.orders', true);
        $this->assertSame(__('Storefront'), $today->json('sources.1.label'));

        // Calendar days: the older sale comes in, and every day of the range has a point.
        $from = LocalTime::now()->subDays(10)->toDateString();
        $to = LocalTime::today();
        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}&period=range&from={$from}&to={$to}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('period', 'range')
            ->assertJsonPath('totals.sales', '5500.00')
            ->assertJsonPath('totals.orders', 3)
            ->assertJsonCount(11, 'trend.points');

        // A range that ends before it starts falls back to today.
        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}&period=range&from={$to}&to={$from}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('period', 'today');

        // Another company's figures are never reachable, and a company must be named.
        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$beta->id}", $this->bearer($token))->assertNotFound();
        $this->getJson('/api/v1/app/office/warehouse/selling', $this->bearer($token))->assertNotFound();

        // The Selling door on the Warehouse Center.
        $this->getJson("/api/v1/app/office/warehouse/home?company_id={$alpha->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('can_selling', true)
            ->assertJsonPath('can_orders', true)
            ->assertJsonPath('selling.sales_today', '4000.00')
            ->assertJsonPath('selling.orders_today', 2)
            ->assertJsonPath('selling.waiting', 1);

        // A tapped source opens the orders it counted, and only those.
        $this->getJson("/api/v1/app/office/orders?company_id={$alpha->id}&source=storefront&site={$site->id}&period=today&counted=1", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('counts.all', 1)
            ->assertJsonPath('narrowed.source', 'storefront')
            ->assertJsonPath('narrowed.counted', true)
            ->assertJsonPath('narrowed.to', LocalTime::today())
            ->assertJsonCount(1, 'items');
        $this->getJson("/api/v1/app/office/orders?company_id={$alpha->id}&source=admin&period=today", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('counts.all', 2)
            ->assertJsonCount(2, 'items');
        $this->getJson("/api/v1/app/office/orders?company_id={$alpha->id}&status=waiting", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('counts.waiting', 1)
            ->assertJsonPath('narrowed', null)
            ->assertJsonCount(1, 'items');

        $this->getJson("/api/v1/app/office/customers?company_id={$alpha->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(5, 'items');
        $this->getJson("/api/v1/app/office/customers?company_id={$beta->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(0, 'items');
    }

    public function test_someone_with_the_reports_but_not_the_orders_sees_the_figures_only(): void
    {
        $alpha = $this->company('Alpha');
        $staff = $this->staffOf([$alpha], 'inventory_staff');
        $token = $this->tokenFor($staff);
        $this->order($alpha, 'Fan', 1, 1500, Order::STATUS_CONFIRMED, Order::SOURCE_ADMIN, LocalTime::today());

        $this->getJson("/api/v1/app/office/warehouse/selling?company_id={$alpha->id}&period=week", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('period', 'week')
            ->assertJsonPath('totals.sales', '1500.00')
            ->assertJsonPath('stages', null)
            ->assertJsonPath('can.orders', false)
            ->assertJsonPath('can.customers', false);

        $this->getJson("/api/v1/app/office/warehouse/home?company_id={$alpha->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('can_selling', true)
            ->assertJsonPath('can_orders', false);

        $this->getJson("/api/v1/app/office/orders?company_id={$alpha->id}", $this->bearer($token))->assertForbidden();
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

    /** @param  list<Company>  $companies */
    private function staffOf(array $companies, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $sync = [];
        foreach ($companies as $i => $company) {
            $sync[$company->id] = ['role' => $role, 'is_default' => $i === 0];
        }
        $user->companies()->sync($sync);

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

    private function order(Company $company, string $productName, int $qty, float $unitPrice, string $status, string $source, string $date, ?int $siteId = null): Order
    {
        return app(CompanyContext::class)->within($company, function () use ($company, $productName, $qty, $unitPrice, $status, $source, $date, $siteId): Order {
            $customer = Customer::query()->create([
                'company_id' => $company->id,
                'name' => 'Customer '.uniqid(),
                'phone' => '017'.random_int(10000000, 99999999),
                'address' => 'Dhaka',
                'is_active' => true,
            ]);

            $product = Product::query()->firstOrCreate(['name' => $productName], [
                'company_id' => $company->id,
                'sku' => strtoupper(substr($productName, 0, 2)).'-'.uniqid(),
                'cost_price' => 500,
                'price' => $unitPrice,
                'sale_price' => $unitPrice,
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

            $order = Order::query()->create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'status' => Order::STATUS_CONFIRMED,
                'source' => $source,
                'storefront_setting_id' => $siteId,
                'delivery_method' => Order::DELIVERY_COURIER,
                'order_date' => $date,
            ]);

            OrderItem::query()->create([
                'company_id' => $company->id,
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'unit_cost' => 500,
            ]);

            if ($status !== Order::STATUS_CONFIRMED) {
                // Straight to the wanted status, as an imported or older order would be stored.
                Order::query()->whereKey($order->id)->update(['status' => $status]);
            }

            return $order->fresh();
        });
    }
}
