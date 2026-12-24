<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\IncompleteOrders;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontCartRecord;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerIncompleteOrderService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Phase 1 incomplete orders: only the reseller's own abandoned carts are
 * listed, contacted mark sticks, one-click convert creates exactly one
 * order for that reseller, and another reseller's record is a 404.
 */
class ResellerPhase1IncompleteOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $a;

    protected Customer $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Phase1 Co', 'slug' => 'phase1-'.Str::random(6),
            'domain' => 'phase1-'.Str::random(6).'.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'P1', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'theme_color' => '#0F766E', 'is_published' => true,
            'new_customer_delivery_advance_enabled' => false, 'reseller_cost_per_unit' => 10,
            'delivery_first_kg_inside' => 70, 'delivery_first_kg_outside' => 110, 'delivery_additional_per_kg' => 20,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->a = $this->makeReseller('a');
        $this->b = $this->makeReseller('b');
        Queue::fake();
    }

    public function test_only_own_incomplete_orders_are_listed_and_contacted_mark_works(): void
    {
        $mine = $this->makeCart($this->a, 'My Buyer', '01722000011');
        $theirs = $this->makeCart($this->b, 'Other Secret Buyer', '01722000012');
        $mainStore = $this->makeCart(null, 'Main Store Buyer', '01722000013');
        $converted = $this->makeCart($this->a, 'Done Buyer', '01722000014', StorefrontCartRecord::STATUS_CONVERTED);

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->a, 'customer');

        Livewire::test(IncompleteOrders::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs, $mainStore, $converted])
            ->assertDontSee('Other Secret Buyer')
            ->callTableAction('markContacted', $mine);

        $this->assertNotNull($mine->fresh()->contacted_at);
    }

    public function test_convert_creates_one_order_for_the_reseller_and_cannot_run_twice(): void
    {
        $product = $this->pickProduct($this->a, 'Incomplete Item', stock: 20, price: 450);
        $cart = $this->makeCart($this->a, 'Buyer', '01722000009', items: [
            ['product_id' => $product->getKey(), 'variant_id' => null, 'quantity' => 2],
        ]);

        $order = app(ResellerIncompleteOrderService::class)->convert($this->a, $cart);

        $this->assertSame((int) $this->a->getKey(), (int) $order->reseller_customer_id);
        $this->assertSame(1, Order::query()->where('reseller_customer_id', $this->a->getKey())->count());
        $this->assertSame(StorefrontCartRecord::STATUS_CONVERTED, $cart->fresh()->status);
        $this->assertSame((int) $order->getKey(), (int) $cart->fresh()->recovered_order_id);

        // Second convert (double click / another tab): no duplicate order.
        try {
            app(ResellerIncompleteOrderService::class)->convert($this->a, $cart->fresh());
            $this->fail('Converting twice should have been refused.');
        } catch (ValidationException) {
            $this->assertSame(1, Order::query()->where('reseller_customer_id', $this->a->getKey())->count());
        }
    }

    public function test_another_resellers_incomplete_order_is_a_404(): void
    {
        $theirs = $this->makeCart($this->b, 'Other Buyer', '01722000015');

        $this->expectException(NotFoundHttpException::class);

        app(ResellerIncompleteOrderService::class)->convert($this->a, $theirs);
    }

    public function test_convert_without_customer_details_is_refused_and_cart_untouched(): void
    {
        $product = $this->pickProduct($this->a, 'No Details Item', stock: 20, price: 450);
        $cart = $this->makeCart($this->a, null, null, items: [
            ['product_id' => $product->getKey(), 'variant_id' => null, 'quantity' => 1],
        ], address: null);

        try {
            app(ResellerIncompleteOrderService::class)->convert($this->a, $cart);
            $this->fail('Convert without name/phone/address should have been refused.');
        } catch (ValidationException) {
            $this->assertSame(StorefrontCartRecord::STATUS_CHECKOUT_STARTED, $cart->fresh()->status);
            $this->assertSame(0, Order::query()->count());
        }
    }

    protected function makeReseller(string $tag): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$tag, 'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved', 'reseller_slug' => 'reseller-'.$tag.'-'.Str::random(6),
            'business_name' => 'Shop '.$tag, 'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer;
    }

    protected function pickProduct(Customer $reseller, string $name, int $stock, float $price): Product
    {
        $product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => 'INC-'.Str::random(6),
            'price' => $price, 'sale_price' => $price, 'cost_price' => 200, 'stock' => 0, 'unit' => 'pcs',
            'reorder_level' => 1, 'vat_rate' => 0, 'tier_prices' => [],
            'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ])->fresh();
        StockMovement::query()->create(['product_id' => $product->getKey(), 'type' => 'opening', 'quantity' => $stock]);
        ResellerProduct::query()->create([
            'customer_id' => $reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true,
        ]);

        return $product->fresh();
    }

    protected function makeCart(
        ?Customer $reseller,
        ?string $name,
        ?string $phone,
        string $status = StorefrontCartRecord::STATUS_CHECKOUT_STARTED,
        array $items = [],
        ?string $address = 'Dhaka, Mirpur',
    ): StorefrontCartRecord {
        return StorefrontCartRecord::query()->create([
            'company_id' => $this->company->getKey(),
            'reseller_customer_id' => $reseller?->getKey(),
            'session_id' => (string) Str::uuid(),
            'phone' => $phone,
            'customer_name' => $name,
            'address' => $address,
            'items' => $items,
            'subtotal' => 900,
            'status' => $status,
            'checkout_started_at' => now(),
            'last_activity_at' => now(),
        ]);
    }
}
