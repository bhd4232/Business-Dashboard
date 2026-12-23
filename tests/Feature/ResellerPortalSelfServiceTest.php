<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\CreateOrder;
use App\Filament\Reseller\Pages\Profile;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ResellerLevel;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerNotificationService;
use App\Services\ResellerOrderPlacementService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What a reseller can do for themselves (audit items, 2026-12-23): print an order's invoice in their store's name,
 * have a past buyer's details filled in, edit their business name, see their amounts and switch their SMS off.
 */
class ResellerPortalSelfServiceTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected string $portal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Parent Company', 'slug' => 'self-co', 'domain' => 'self-co.example.test', 'domain_verified' => true,
            'phone' => '01999999999', 'invoice_prefix' => 'SLF', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create([
            'company_id' => $this->company->getKey(), 'is_published' => true, 'new_customer_delivery_advance_enabled' => false,
            'reseller_return_charge' => 60, 'reseller_min_withdrawal' => 500,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->reseller = $this->makeReseller('Anna Shop', '01711000001');
        $this->portal = 'http://'.$this->company->resellerPortalHost().'/portal';
    }

    public function test_the_invoice_is_in_the_resellers_name_and_only_for_their_own_live_order(): void
    {
        $mine = $this->order($this->reseller, 'SLF-1', '01800000001', 'Karim', 'Mirpur, Dhaka');
        $other = $this->order($this->makeReseller('Other Shop', '01711000002'), 'SLF-2', '01800000002', 'Rahim', 'Uttara');
        $cancelled = $this->order($this->reseller, 'SLF-3', '01800000003', 'Jamal', 'Bogura', Order::STATUS_CANCELLED);
        $this->actingAs($this->reseller, 'customer');

        $this->get($this->portal.'/orders/'.$mine->getKey().'/invoice')->assertOk()
            ->assertSee('Anna Shop')->assertSee('SLF-1')->assertSee('Karim')
            ->assertDontSee('Parent Company')->assertDontSee('01999999999');
        $this->get($this->portal.'/orders/'.$other->getKey().'/invoice')->assertNotFound();
        $this->get($this->portal.'/orders/'.$cancelled->getKey().'/invoice')->assertNotFound();
    }

    public function test_a_past_buyers_details_fill_the_empty_boxes_from_this_resellers_orders_only(): void
    {
        $this->order($this->reseller, 'SLF-1', '01800000001', 'Karim', 'Mirpur, Dhaka');
        $this->order($this->makeReseller('Other Shop', '01711000002'), 'SLF-2', '01800000002', 'Rahim', 'Uttara');
        $this->asPortal();

        Livewire::test(CreateOrder::class)->call('fillFromPastOrder', '01800000001')
            ->assertSet('data.name', 'Karim')->assertSet('data.address', 'Mirpur, Dhaka');

        // What was typed is never overwritten, and another reseller's buyer is not looked up.
        Livewire::test(CreateOrder::class)->set('data.name', 'Typed')->call('fillFromPastOrder', '01800000001')
            ->assertSet('data.name', 'Typed');
        Livewire::test(CreateOrder::class)->call('fillFromPastOrder', '01800000002')
            ->assertSet('data.name', null)->assertSet('data.address', null);
    }

    public function test_the_profile_keeps_the_business_name_shows_the_amounts_and_can_switch_sms_off(): void
    {
        $level = ResellerLevel::query()->create(['company_id' => $this->company->getKey(), 'name' => 'Gold', 'return_charge' => 30]);
        $this->reseller->forceFill(['reseller_level_id' => $level->getKey()])->save();
        $this->asPortal();

        Livewire::test(Profile::class)
            ->assertSeeHtml('data-profile-amounts')
            ->assertSee('30')->assertSee('500')
            ->fillForm(['business_name' => '  New Shop  ', 'sms' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $reseller = $this->reseller->fresh();
        $this->assertSame('New Shop', $reseller->business_name);
        $this->assertTrue((bool) $reseller->reseller_sms_off);

        Http::fake();
        $this->assertFalse(app(ResellerNotificationService::class)->send(
            (int) $this->company->getKey(), ResellerNotificationService::EVENT_APPROVED, (int) $reseller->getKey(), null, null,
        ));
        Http::assertNothingSent();
    }

    public function test_a_returning_buyer_takes_the_address_typed_on_the_new_order(): void
    {
        // The parcel is booked with the address on the customer record, so an old one would send it to the wrong place.
        $this->order($this->reseller, 'SLF-1', '01800000001', 'Karim', 'Mirpur, Dhaka');
        $reseller = $this->makeReseller('Other Shop', '01711000002');

        $this->buyerFor('01800000001', 'Karim Mia', 'Uttara, Dhaka');
        $buyer = Customer::query()->where('phone', '01800000001')->sole();
        $this->assertSame(['Karim Mia', 'Uttara, Dhaka'], [$buyer->name, $buyer->address]);

        // A reseller account that receives an order keeps its own details.
        $this->buyerFor('01711000002', 'Someone', 'Elsewhere');
        $this->assertSame('Other Shop Owner', $reseller->fresh()->name);
    }

    protected function buyerFor(string $phone, string $name, string $address): void
    {
        $service = app(ResellerOrderPlacementService::class);
        (fn () => $this->buyer(['name' => $name, 'phone' => $phone, 'address' => $address]))->call($service);
    }

    protected function asPortal(): void
    {
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');
    }

    protected function makeReseller(string $shop, string $phone): Customer
    {
        app(CompanyContext::class)->set($this->company);

        return Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => $shop.' Owner', 'phone' => $phone, 'business_name' => $shop,
            'reseller_status' => 'approved', 'reseller_slug' => Str::slug($shop), 'is_active' => true,
        ]);
    }

    protected function order(Customer $reseller, string $number, string $phone, string $name, string $address, string $status = Order::STATUS_CONFIRMED): Order
    {
        app(CompanyContext::class)->set($this->company);
        $buyer = Customer::query()->create(['company_id' => $this->company->getKey(), 'name' => $name, 'phone' => $phone, 'address' => $address, 'is_active' => true]);

        return Order::withoutEvents(fn () => Order::query()->create([
            'company_id' => $this->company->getKey(), 'order_number' => $number, 'customer_id' => $buyer->getKey(),
            'reseller_customer_id' => $reseller->getKey(), 'customer_name' => $name, 'order_date' => now()->toDateString(),
            'subtotal' => 200, 'discount' => 0, 'vat' => 0, 'shipping_fee' => 0, 'total_amount' => 200,
            'paid_amount' => 0, 'due_amount' => 200, 'status' => $status, 'source' => Order::SOURCE_STOREFRONT,
        ]));
    }
}
