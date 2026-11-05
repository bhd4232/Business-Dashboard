<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Orders as ResellerOrders;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerCommission;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\ResellerCommissionService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-05: staff placing an order in the ERP can assign it to
 * a reseller. It then shows in that reseller's own portal and the profit
 * (the order's unit price minus what the reseller pays the store) is booked in
 * their Earnings, exactly like an order they placed themselves.
 */
class OrderAssignToResellerTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $buyer;

    private Customer $reseller;

    private Product $rated;

    private Product $unrated;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Assign Co', 'slug' => 'assign-co', 'invoice_prefix' => 'ASG', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->withSession(['current_company_id' => $this->company->id]);
        // The company adds 10 per unit on top of the wholesale rate: a rated product costs the reseller 110.
        $this->company->storefrontSetting()->create(['theme_color' => '#0F766E', 'is_published' => true, 'reseller_cost_per_unit' => 10]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->buyer = Customer::query()->create(['name' => 'End Buyer', 'phone' => '01766666666', 'opening_balance' => 0, 'is_active' => true]);
        $this->reseller = $this->makeReseller('Rina Shop', '01911111111', 'approved');
        $this->rated = $this->product('Rated Product', 100);
        $this->unrated = $this->product('Plain Product', null);
    }

    private function makeReseller(string $business, string $phone, string $status): Customer
    {
        return Customer::query()->create([
            'name' => 'Owner of '.$business, 'phone' => $phone, 'reseller_status' => $status, 'reseller_slug' => str($business)->slug()->toString(),
            'business_name' => $business, 'password' => Hash::make('secret-password'), 'is_active' => true, 'opening_balance' => 0,
        ]);
    }

    private function product(string $name, ?float $tier): Product
    {
        $product = Product::query()->create([
            'name' => $name, 'sku' => str($name)->slug()->upper()->toString(), 'price' => 200, 'sale_price' => 200,
            'cost_price' => 60, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true,
            'status' => Product::STATUS_AVAILABLE, 'tier_prices' => $tier === null ? [] : [['min_qty' => 1, 'price' => $tier]],
        ]);
        $product->setStockFromProductForm(20);

        return $product->refresh();
    }

    /** @param  array<string, mixed>  $extra */
    private function place(array $extra = []): Order
    {
        Livewire::test(CreateOrder::class)
            ->fillForm([
                'customer_id' => $this->buyer->id,
                'order_date' => now()->toDateString(),
                'status' => Order::STATUS_CONFIRMED,
                'delivery_status' => CourierBooking::STATUS_NOT_BOOKED,
                'items' => [
                    ['product_id' => $this->rated->id, 'quantity' => 2, 'unit_price' => 250],
                    ['product_id' => $this->unrated->id, 'quantity' => 1, 'unit_price' => 300],
                ],
                ...$extra,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        return Order::query()->sole();
    }

    public function test_an_assigned_order_books_the_resellers_profit_from_the_unit_price(): void
    {
        $order = $this->place(['reseller_customer_id' => $this->reseller->id]);

        $this->assertSame($this->reseller->id, (int) $order->reseller_customer_id);

        // The rated line is frozen at what the reseller pays: 100 + 10 = 110. The plain one has no wholesale rate.
        $this->assertEquals(110.0, (float) $order->items()->where('product_id', $this->rated->id)->value('reseller_base_price'));
        $this->assertNull($order->items()->where('product_id', $this->unrated->id)->value('reseller_base_price'));

        // Profit = (250 - 110) x 2 = 280, pending until delivered; the no-rate line earns nothing.
        $commission = ResellerCommission::withoutGlobalScopes()->where('order_id', $order->getKey())->sole();
        $this->assertSame($this->reseller->id, (int) $commission->customer_id);
        $this->assertEquals(280.0, (float) $commission->amount);
        $this->assertSame(ResellerCommission::STATUS_PENDING, $commission->status);
        $this->assertEquals(280.0, app(ResellerCommissionService::class)->balances($this->reseller)['pending']);

        // Delivered: the profit becomes payable.
        $order->refresh()->forceFill(['delivery_status' => CourierBooking::STATUS_DELIVERED])->save();
        $this->assertSame(ResellerCommission::STATUS_PAYABLE, $commission->refresh()->status);
        $this->assertEquals(280.0, app(ResellerCommissionService::class)->balances($this->reseller)['earned']);
    }

    public function test_the_reseller_sees_the_assigned_order_in_their_own_portal(): void
    {
        $order = $this->place(['reseller_customer_id' => $this->reseller->id]);
        $other = $this->makeReseller('Other Shop', '01922222222', 'approved');

        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');
        Livewire::test(ResellerOrders::class)->assertCanSeeTableRecords([$order]);

        // Another reseller does not.
        $this->actingAs($other, 'customer');
        Livewire::test(ResellerOrders::class)->assertCanNotSeeTableRecords([$order]);
    }

    public function test_an_order_without_a_reseller_is_unchanged(): void
    {
        $order = $this->place();

        $this->assertNull($order->reseller_customer_id);
        $this->assertNull($order->items()->whereNotNull('reseller_base_price')->first());
        $this->assertSame(0, ResellerCommission::withoutGlobalScopes()->count());
    }

    public function test_only_an_approved_reseller_of_the_company_can_be_picked(): void
    {
        $pending = $this->makeReseller('Pending Shop', '01933333333', 'pending');

        Livewire::test(CreateOrder::class)
            ->fillForm([
                'customer_id' => $this->buyer->id,
                'order_date' => now()->toDateString(),
                'status' => Order::STATUS_CONFIRMED,
                'delivery_status' => CourierBooking::STATUS_NOT_BOOKED,
                'items' => [['product_id' => $this->rated->id, 'quantity' => 1, 'unit_price' => 250]],
                'reseller_customer_id' => $pending->id,
            ])
            ->call('create')
            ->assertHasFormErrors(['reseller_customer_id']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_field_is_hidden_when_the_company_has_no_reseller_program(): void
    {
        $this->company->forceFill(['reseller_module_enabled' => false])->save();
        app(CompanyContext::class)->set($this->company->fresh());

        Livewire::test(CreateOrder::class)->assertFormFieldIsHidden('reseller_customer_id');
    }

    public function test_the_reseller_cannot_be_changed_from_the_edit_page(): void
    {
        $order = $this->place(['reseller_customer_id' => $this->reseller->id]);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->assertFormFieldIsVisible('reseller_customer_id')
            ->assertFormFieldIsDisabled('reseller_customer_id');
    }
}
