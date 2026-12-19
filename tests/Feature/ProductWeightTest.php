<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Support\ProductViewData;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CourierService;
use App\Services\ProductCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Owner report 2026-12-17: a weight typed on a product often did not show anywhere, and the courier did not get it.
 * The product page shows the product's and each variation's weight, the CSV carries it, and the courier gets the
 * order's own weight instead of a fixed 0.5 kg.
 */
class ProductWeightTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create(['name' => 'Weight Co', 'slug' => 'weight-co', 'invoice_prefix' => 'WGT', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        Auth::login(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    public function test_the_product_page_shows_the_product_weight_and_each_variations_weight(): void
    {
        $plain = Product::query()->create(['name' => 'Kettle', 'sku' => 'KET-1', 'price' => 900, 'sale_price' => 900, 'weight_kg' => 1.25]);
        $this->assertSame('1.25', ProductViewData::for($plain)['weight']);

        $variable = Product::query()->create(['name' => 'Shirt', 'sku' => 'SHT-1', 'price' => 500, 'sale_price' => 500, 'has_variants' => true]);
        ProductVariant::query()->create(['product_id' => $variable->getKey(), 'sku' => 'SHT-1-M', 'options' => ['Size' => 'M'], 'sale_price' => 500, 'weight_kg' => 0.3]);
        ProductVariant::query()->create(['product_id' => $variable->getKey(), 'sku' => 'SHT-1-L', 'options' => ['Size' => 'L'], 'sale_price' => 500]);

        $data = ProductViewData::for($variable->fresh());
        $this->assertNull($data['weight']);
        $this->assertTrue($data['variantWeights'], 'The page says the weight is set on each variation instead of a bare dash.');
        $this->assertSame(['0.3', null], array_column($data['variants'], 'weight'));
    }

    public function test_the_product_csv_exports_and_imports_the_weight_and_an_old_file_keeps_it(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "sku,name,sale_price,weight_kg\nCSV-1,Lamp,1200,0.75\n");
        app(ProductCsvService::class)->import($path);
        $this->assertSame('0.750', (string) Product::query()->where('sku', 'CSV-1')->value('weight_kg'));

        // A file made before the weight column (or an empty cell) does not wipe the weight.
        file_put_contents($path, "sku,name,sale_price\nCSV-1,Lamp,1300\n");
        app(ProductCsvService::class)->import($path);
        $this->assertSame('0.750', (string) Product::query()->where('sku', 'CSV-1')->value('weight_kg'));
        @unlink($path);

        $this->assertContains('weight_kg', ProductCsvService::HEADINGS);
        $export = app(ProductCsvService::class)->export();
        ob_start();
        $export->sendContent();
        $csv = (string) ob_get_clean();
        $this->assertStringContainsString('weight_kg', strtok($csv, "\n"));
        $this->assertStringContainsString(',0.75', $csv);
    }

    public function test_the_courier_gets_the_orders_own_weight(): void
    {
        $kettle = Product::query()->create(['name' => 'Kettle', 'sku' => 'KET-2', 'price' => 900, 'sale_price' => 900, 'weight_kg' => 1.2]);
        $cup = Product::query()->create(['name' => 'Cup', 'sku' => 'CUP-2', 'price' => 100, 'sale_price' => 100, 'weight_kg' => 0.25]);
        $customer = Customer::query()->create(['name' => 'Weigh', 'phone' => '01711112222', 'address' => 'Dhaka']);
        $order = Order::query()->create(['customer_id' => $customer->getKey(), 'status' => Order::STATUS_DRAFT]);
        OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $kettle->getKey(), 'quantity' => 1, 'unit_price' => 900]);
        OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $cup->getKey(), 'quantity' => 2, 'unit_price' => 100]);
        $order = $order->fresh();

        $this->assertEqualsWithDelta(1.7, $order->totalWeightKg(), 0.0001);
        $defaults = app(CourierService::class)->bookingFormDefaults($order);
        $this->assertEqualsWithDelta(1.7, $defaults['ph_item_weight'], 0.0001);
        $this->assertSame(1700, $defaults['rx_parcel_weight']);

        // No product has a weight: the old fixed value is kept.
        $light = Order::query()->create(['customer_id' => $customer->getKey(), 'status' => Order::STATUS_DRAFT]);
        OrderItem::query()->create(['order_id' => $light->getKey(), 'product_id' => Product::query()->create(['name' => 'Pen', 'sku' => 'PEN-2', 'price' => 10, 'sale_price' => 10])->getKey(), 'quantity' => 1, 'unit_price' => 10]);
        $this->assertNull($light->fresh()->totalWeightKg());
        $this->assertSame(0.5, $light->fresh()->courierWeightKg());
    }
}
