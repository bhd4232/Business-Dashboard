<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerCommission;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Models\Customer;
use App\Services\CompanyContext;
use App\Services\ResellerOrderAssignmentService;
use App\Services\ResellerOrderPlacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Owner request (2026-11-18): the reseller's "Your cost" of a cash-on-delivery order is every product's store rate
 * plus the delivery charge (sale amount - cost = profit), and a product added to the order after it was placed
 * keeps its store rate too instead of dropping out of the cost and the profit.
 */
class ResellerOrderCostTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected Product $necklace;

    protected Product $keychain;

    protected Product $lipstick;

    protected ProductVariant $shade;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Parcel Co', 'slug' => 'parcel-co', 'domain' => 'parcel-co.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'PCL', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => false, 'reseller_cost_per_unit' => 0,
            'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
        ]);
        app(CompanyContext::class)->set($this->company);

        $customer = new Customer([
            'name' => 'Reseller', 'phone' => '01711000001', 'reseller_status' => 'approved',
            'reseller_slug' => 'r-'.Str::random(6), 'business_name' => 'Shop', 'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();
        $this->reseller = $customer;

        $this->necklace = $this->product('Necklace', 700, ['reseller_wholesale_rate' => 430, 'reseller_suggested_price' => 720]);
        $this->keychain = $this->product('Keychain', 120, ['tier_prices' => [['min_qty' => 1, 'price' => 45]]]);
        $this->lipstick = $this->product('Lipstick', 100, ['has_variants' => true]);
        $this->shade = ProductVariant::query()->create([
            'company_id' => $this->company->getKey(), 'product_id' => $this->lipstick->getKey(), 'sku' => 'LIP-119',
            'options' => ['Color Code' => '119'], 'sale_price' => 95, 'reseller_suggested_price' => 100,
            'cost_price' => 40, 'stock' => 0, 'is_active' => true,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $this->lipstick->getKey(), 'product_variant_id' => $this->shade->getKey(), 'type' => 'opening', 'quantity' => 50]);
    }

    public function test_the_accounts_box_adds_up_products_plus_delivery_against_the_sale_amount(): void
    {
        $order = $this->place([
            ['product_id' => $this->lipstick->getKey(), 'variant_id' => $this->shade->getKey(), 'quantity' => 1, 'price' => 100],
            ['product_id' => $this->keychain->getKey(), 'quantity' => 1, 'price' => 120],
            ['product_id' => $this->necklace->getKey(), 'quantity' => 1, 'price' => 720],
        ]);

        $this->assertSame(1050.0, (float) $order->total_amount);
        $this->assertSame(110.0, (float) $order->shipping_fee);

        $commission = ResellerCommission::query()->where('order_id', $order->getKey())->sole();
        // Products 95 + 45 + 430, delivery 110 on top: cost 680, profit 1050 - 680.
        $this->assertSame(570.0, (float) $commission->base_amount);
        $this->assertSame(370.0, (float) $commission->amount);

        $html = $this->detailHtml($order);
        $this->assertStringContainsString('Cost of the products', $html);
        $this->assertMatchesRegularExpression('/data-order-delivery>[^<]*110/', $html);
        $this->assertMatchesRegularExpression('/data-order-cost>[^<]*680/', $html);
        $this->assertStringContainsString('370', $html);
        $this->assertStringNotContainsString('data-missing-cost', $html);
    }

    public function test_a_product_added_to_the_order_later_keeps_the_stores_rate_and_counts_in_the_cost_and_profit(): void
    {
        $order = $this->place([['product_id' => $this->necklace->getKey(), 'quantity' => 1, 'price' => 720]]);
        $commission = fn (): ResellerCommission => ResellerCommission::query()->where('order_id', $order->getKey())->sole();

        $this->assertSame(430.0, (float) $commission()->base_amount);
        $this->assertSame(290.0, (float) $commission()->amount);

        // Staff add two products to the order in the ERP: a plain product and a variation.
        $key = OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $this->keychain->getKey(), 'quantity' => 1, 'unit_price' => 120]);
        $lip = OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $this->lipstick->getKey(), 'product_variant_id' => $this->shade->getKey(), 'quantity' => 1, 'unit_price' => 100]);

        $this->assertSame(45.0, (float) $key->fresh()->reseller_base_price);
        $this->assertSame(95.0, (float) $lip->fresh()->reseller_base_price);
        $this->assertSame(570.0, (float) $commission()->base_amount);
        $this->assertSame(370.0, (float) $commission()->amount);
        $this->assertMatchesRegularExpression('/data-order-cost>[^<]*680/', $this->detailHtml($order->fresh()));
    }

    public function test_a_product_with_no_wholesale_rate_stays_without_a_cost_and_the_box_says_so(): void
    {
        $order = $this->place([['product_id' => $this->necklace->getKey(), 'quantity' => 1, 'price' => 720]]);
        $plain = $this->product('Plain', 80, []);

        $line = OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $plain->getKey(), 'quantity' => 1, 'unit_price' => 80]);

        $this->assertNull($line->fresh()->reseller_base_price);
        $this->assertStringContainsString('data-missing-cost', $this->detailHtml($order->fresh()));
    }

    public function test_the_repair_command_prices_old_lines_only_with_apply(): void
    {
        $order = $this->place([['product_id' => $this->necklace->getKey(), 'quantity' => 1, 'price' => 720]]);
        // An old order: the line was added without its cost, before new lines were priced.
        $old = $this->unpricedLine($order);
        $commission = fn (): ResellerCommission => ResellerCommission::query()->where('order_id', $order->getKey())->sole();
        $this->assertNull($old->fresh()->reseller_base_price);
        $this->assertSame(290.0, (float) $commission()->amount);

        $this->artisan('reseller:repair-order-costs')->assertSuccessful();

        $this->assertNull($old->fresh()->reseller_base_price);
        $this->assertSame(290.0, (float) $commission()->amount);

        $this->artisan('reseller:repair-order-costs', ['--apply' => true])->assertSuccessful();

        $this->assertSame(45.0, (float) $old->fresh()->reseller_base_price);
        $this->assertSame(365.0, (float) $commission()->amount);
        $this->assertSame(1, app(ResellerOrderAssignmentService::class)->repairMissingCosts($this->orderWithMissingLine()));
    }

    protected function orderWithMissingLine(): Order
    {
        $order = $this->place([['product_id' => $this->necklace->getKey(), 'quantity' => 1, 'price' => 720]]);
        $this->unpricedLine($order);

        return $order->fresh();
    }

    /** A keychain line that kept no store rate, as lines added before new lines were priced. */
    protected function unpricedLine(Order $order): OrderItem
    {
        $line = OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $this->keychain->getKey(), 'quantity' => 1, 'unit_price' => 120]);
        $line->forceFill(['reseller_base_price' => null])->saveQuietly();
        app(\App\Services\ResellerCommissionService::class)->sync($order->fresh());

        return $line->fresh();
    }

    protected function detailHtml(Order $order): string
    {
        return view('filament.reseller.pages.partials.order-detail', [
            'order' => $order->fresh(['items.product', 'customer', 'latestCourierBooking.provider', 'statusTransitions', 'resellerCommission', 'resellerAdvancePayments.paymentMethod', 'extraShipments.items']),
            'currency' => 'BDT',
        ])->render();
    }

    protected function place(array $lines): Order
    {
        return app(ResellerOrderPlacementService::class)->place($this->reseller, [
            'name' => 'Buyer', 'phone' => '01877886233', 'address' => 'Gazipur, Sreepur, MC Bazar', 'note' => null,
        ], $lines, separate: true);
    }

    protected function product(string $name, float $price, array $extra): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'OC-'.Str::random(6),
            'price' => $price, 'sale_price' => $price, 'cost_price' => 20, 'stock' => 0, 'unit' => 'pcs',
            'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ] + $extra)->fresh();
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => 50]);
        ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);

        return $product;
    }
}
