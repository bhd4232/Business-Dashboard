<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Coupons;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerCommission;
use App\Models\ResellerCoupon;
use App\Models\ResellerCouponRedemption;
use App\Models\ResellerProduct;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 reseller coupons. Owner decision 2026-12-22: the discount
 * comes off the reseller's own profit, capped at their margin on the
 * order; ZamZam's base price never changes. A coupon only works in its
 * owner's store.
 *
 * Fixture prices: reseller sells at 550, base 400, margin 150 a piece.
 */
class ResellerPhase2CouponTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $resellerA;

    protected Customer $resellerB;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->setUpStore();
    }

    public function test_coupon_discount_is_capped_at_the_resellers_margin_and_base_is_unchanged(): void
    {
        // 50% of 1,100 would be 550, but the margin on 2 pieces is 300.
        $this->makeCoupon($this->resellerA, 'HALF', ResellerCoupon::TYPE_PERCENT, 50);

        $order = $this->checkout('margin-shop', 2, 'HALF');

        $this->assertSame('300.00', $order->discount);
        $this->assertSame('HALF', $order->coupon_code);
        $this->assertSame('400.00', $order->items->first()->reseller_base_price);

        $commission = ResellerCommission::query()->where('order_id', $order->getKey())->firstOrFail();
        $this->assertSame('800.00', $commission->sales_amount);
        $this->assertSame('800.00', $commission->base_amount);
        $this->assertSame('0.00', $commission->amount);
    }

    public function test_fixed_coupon_comes_off_profit_once(): void
    {
        $this->makeCoupon($this->resellerA, 'FLAT100', ResellerCoupon::TYPE_FIXED, 100);

        $order = $this->checkout('margin-shop', 2, 'flat100');

        $this->assertSame('100.00', $order->discount);

        // Profit was 300, discount 100, so 200 is left -- deducted once,
        // not twice, and the base ZamZam is owed is untouched.
        $commission = ResellerCommission::query()->where('order_id', $order->getKey())->firstOrFail();
        $this->assertSame('1000.00', $commission->sales_amount);
        $this->assertSame('800.00', $commission->base_amount);
        $this->assertSame('200.00', $commission->amount);
    }

    public function test_another_resellers_coupon_and_the_main_store_reject_the_code(): void
    {
        $this->makeCoupon($this->resellerB, 'BONUS', ResellerCoupon::TYPE_FIXED, 50);

        // B's code in A's store.
        $this->post('http://coupon.example.test/store/margin-shop/cart/items/'.$this->product->slug, ['quantity' => 1])->assertRedirect();
        $this->post('http://coupon.example.test/store/margin-shop/checkout', $this->checkoutData('BONUS'))
            ->assertSessionHasErrors('coupon_code');
        $this->assertSame(0, Order::query()->count());

        // And in the main store, where no reseller coupon belongs.
        $this->flushSession();
        $this->post('http://coupon.example.test/cart/items/'.$this->product->slug, ['quantity' => 1])->assertRedirect();
        $this->post('http://coupon.example.test/checkout', $this->checkoutData('BONUS'))
            ->assertSessionHasErrors('coupon_code');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_expired_and_used_up_coupons_fail_and_cancelling_gives_the_use_back(): void
    {
        $expired = $this->makeCoupon($this->resellerA, 'OLD', ResellerCoupon::TYPE_FIXED, 50);
        $expired->update(['expires_at' => now()->subDay()]);

        $this->post('http://coupon.example.test/store/margin-shop/cart/items/'.$this->product->slug, ['quantity' => 1])->assertRedirect();
        $this->post('http://coupon.example.test/store/margin-shop/checkout', $this->checkoutData('OLD'))
            ->assertSessionHasErrors('coupon_code');
        $this->assertSame(0, Order::query()->count());

        $once = $this->makeCoupon($this->resellerA, 'ONCE', ResellerCoupon::TYPE_FIXED, 50, usageLimit: 1);
        $order = $this->checkout('margin-shop', 1, 'ONCE');
        $this->assertSame(1, $once->fresh()->usedCount());

        // The single use is gone.
        $this->post('http://coupon.example.test/store/margin-shop/cart/items/'.$this->product->slug, ['quantity' => 1])->assertRedirect();
        $this->post('http://coupon.example.test/store/margin-shop/checkout', $this->checkoutData('ONCE'))
            ->assertSessionHasErrors('coupon_code');

        // Cancelling the order earns no commission and returns the use.
        $order->update(['status' => Order::STATUS_CANCELLED]);
        $this->assertSame(0, $once->fresh()->usedCount());
        $this->assertSame(
            ResellerCouponRedemption::STATUS_RELEASED,
            ResellerCouponRedemption::query()->where('order_id', $order->getKey())->value('status'),
        );
        $this->assertSame(
            ResellerCommission::STATUS_CANCELLED,
            ResellerCommission::query()->where('order_id', $order->getKey())->value('status'),
        );

        $second = $this->checkout('margin-shop', 1, 'ONCE');
        $this->assertSame('50.00', $second->discount);
    }

    public function test_portal_lists_only_own_coupons(): void
    {
        $this->makeCoupon($this->resellerA, 'ACODE', ResellerCoupon::TYPE_PERCENT, 10);
        $this->makeCoupon($this->resellerB, 'BCODE', ResellerCoupon::TYPE_PERCENT, 10);

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->resellerA, 'customer');

        Livewire::test(Coupons::class)
            ->assertOk()
            ->assertSee('ACODE')
            ->assertDontSee('BCODE');
    }

    protected function checkout(string $slug, int $quantity, string $code): Order
    {
        $this->post("http://coupon.example.test/store/{$slug}/cart/items/".$this->product->slug, ['quantity' => $quantity])
            ->assertRedirect();
        $this->post("http://coupon.example.test/store/{$slug}/checkout", $this->checkoutData($code))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return Order::query()->where('source', Order::SOURCE_STOREFRONT)->with('items')->latest('id')->firstOrFail();
    }

    protected function checkoutData(?string $code = null): array
    {
        return array_filter([
            'name' => 'Coupon Buyer',
            'phone' => '017'.random_int(10000000, 99999999),
            'email' => 'buyer@example.test',
            'address' => 'Mirpur, Dhaka',
            'coupon_code' => $code,
        ]);
    }

    protected function makeCoupon(Customer $reseller, string $code, string $type, float $value, ?int $usageLimit = null): ResellerCoupon
    {
        return ResellerCoupon::query()->create([
            'company_id' => $this->company->getKey(),
            'reseller_customer_id' => $reseller->getKey(),
            'code' => $code,
            'type' => $type,
            'value' => $value,
            'is_active' => true,
            'usage_limit' => $usageLimit,
        ]);
    }

    protected function setUpStore(): void
    {
        $this->company = Company::query()->create([
            'name' => 'Coupon Co',
            'slug' => 'coupon-co',
            'domain' => 'coupon.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'CPN',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
        ]);
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(),
            'theme_color' => '#0F766E',
            'is_published' => true,
            'new_customer_delivery_advance_enabled' => false,
            'reseller_cost_per_unit' => 20,
        ]);
        $this->company = $this->company->fresh();
        app(CompanyContext::class)->set($this->company);

        $this->resellerA = $this->makeReseller('margin-shop');
        $this->resellerB = $this->makeReseller('other-shop');

        // Lowest tier 380 + cost 20 = reseller base 400; suggested 500.
        $this->product = Product::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Tiered Product',
            'sku' => 'CPN-'.Str::random(6),
            'price' => 500,
            'sale_price' => 500,
            'cost_price' => 300,
            'stock' => 0,
            'unit' => 'pcs',
            'reorder_level' => 1,
            'vat_rate' => 0,
            'tier_prices' => [
                ['min_qty' => 10, 'price' => 420],
                ['min_qty' => 50, 'price' => 380],
            ],
            'is_active' => true,
            'status' => Product::STATUS_AVAILABLE,
        ]);
        StockMovement::query()->create(['product_id' => $this->product->getKey(), 'type' => 'opening', 'quantity' => 100]);
        $this->product = $this->product->fresh();

        foreach ([$this->resellerA, $this->resellerB] as $reseller) {
            ResellerProduct::query()->create([
                'customer_id' => $reseller->getKey(),
                'product_id' => $this->product->getKey(),
                'is_active' => true,
                'price' => 550,
            ]);
        }
    }

    protected function makeReseller(string $slug): Customer
    {
        $customer = new Customer([
            'name' => 'Reseller '.$slug,
            'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved',
            'reseller_slug' => $slug,
            'business_name' => 'Shop '.$slug,
            'is_active' => true,
        ]);
        $customer->company_id = $this->company->getKey();
        $customer->forceFill(['password' => Hash::make('secret-password')])->save();

        return $customer;
    }
}
