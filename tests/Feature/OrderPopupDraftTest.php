<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\OrderResource;
use App\Livewire\AdminBottomNavigation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The "Create New Order" popup of the phone bottom bar saves itself as a draft order as soon as it has a customer and a
 * product, so closing it by mistake does not lose the order (owner request 2026-11-28).
 */
class OrderPopupDraftTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Draft Co', 'slug' => 'draft-co', 'invoice_prefix' => 'DRF',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->withSession(['current_company_id' => $company->getKey()]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->customer = Customer::query()->create(['name' => 'Draft Buyer', 'phone' => '01733333333', 'opening_balance' => 0, 'is_active' => true]);
        $this->product = Product::query()->create(['name' => 'Draft Thing', 'sku' => 'DRAFT-1', 'price' => 100, 'sale_price' => 100, 'stock' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE]);
    }

    /** @return array<string, mixed> */
    private function popupData(int $quantity = 2): array
    {
        return [
            'customer_id' => $this->customer->getKey(),
            'order_number' => 'DRF-POPUP-1',
            'order_date' => now()->toDateString(),
            'status' => Order::STATUS_DRAFT,
            'delivery_status' => 'not_booked',
            'items' => [
                ['product_id' => $this->product->getKey(), 'quantity' => $quantity, 'unit_price' => 100],
            ],
        ];
    }

    public function test_nothing_is_saved_until_there_is_a_customer_and_a_product(): void
    {
        Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData(['customer_id' => $this->customer->getKey(), 'items' => [['quantity' => 1]]]);

        $this->assertSame(0, Order::query()->count());

        Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData(['items' => [['product_id' => $this->product->getKey(), 'quantity' => 1, 'unit_price' => 100]]]);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_customer_and_a_product_save_the_popup_as_a_draft_order(): void
    {
        Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData($this->popupData())
            ->assertNotified('Saved as a draft');

        $order = Order::query()->sole();
        $this->assertSame(Order::STATUS_DRAFT, $order->status);
        $this->assertSame($this->customer->getKey(), $order->customer_id);
        $this->assertSame('DRF-POPUP-1', $order->order_number);

        $item = $order->items()->sole();
        $this->assertSame($this->product->getKey(), $item->product_id);
        $this->assertSame(2, $item->quantity);
        $this->assertSame(200.0, (float) $order->fresh()->subtotal);
    }

    public function test_a_later_change_updates_the_same_draft(): void
    {
        $component = Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData($this->popupData());

        $first = Order::query()->sole();

        $component->setActionData($this->popupData(quantity: 5));

        $order = Order::query()->sole();
        $this->assertSame($first->getKey(), $order->getKey());
        $this->assertSame(5, $order->items()->sole()->quantity);
    }

    public function test_the_customer_is_not_told_about_a_draft_that_is_still_being_filled_in(): void
    {
        Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData($this->popupData());

        // A normally created order logs its "order placed" SMS decision (sent, or skipped for want of wording).
        $this->assertSame(0, SmsLog::query()->count());
    }

    public function test_staff_get_no_new_order_alert_for_the_draft_but_one_for_the_finished_order(): void
    {
        $staff = auth()->user();

        $component = Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData($this->popupData());

        $this->assertSame(0, $staff->notifications()->count());

        $component->callMountedAction();

        $this->assertSame(1, $staff->notifications()->count());
    }

    public function test_a_draft_takes_nothing_from_stock(): void
    {
        Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData($this->popupData(quantity: 7));

        $this->assertSame(0, $this->product->fresh()->stockMovements()->count());
    }

    public function test_creating_the_order_replaces_the_draft_instead_of_adding_a_second_order(): void
    {
        Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData($this->popupData())
            ->callMountedAction()
            ->assertRedirect(OrderResource::getUrl('index', panel: 'admin'));

        $order = Order::query()->sole();
        $this->assertSame('DRF-POPUP-1', $order->order_number);
        $this->assertSame(1, $order->items()->count());
    }

    public function test_closing_the_popup_leaves_the_draft_in_orders_and_a_new_popup_starts_a_new_one(): void
    {
        Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData($this->popupData())
            ->unmountAction();

        $this->assertSame(1, Order::query()->where('status', Order::STATUS_DRAFT)->count());

        Livewire::test(AdminBottomNavigation::class)
            ->mountAction('createOrder')
            ->setActionData([...$this->popupData(), 'order_number' => 'DRF-POPUP-2']);

        $this->assertSame(2, Order::query()->where('status', Order::STATUS_DRAFT)->count());
    }

    public function test_the_draft_id_cannot_be_set_from_the_browser(): void
    {
        $other = Order::query()->create(['customer_id' => $this->customer->getKey(), 'status' => Order::STATUS_DRAFT]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(AdminBottomNavigation::class)->set('autosavedOrderId', $other->getKey());
    }

    public function test_a_user_who_cannot_create_orders_gets_no_draft_even_with_a_tampered_popup_state(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'inventory_staff', 'is_active' => true]));

        Livewire::test(AdminBottomNavigation::class)
            ->set('mountedActions', [['name' => 'createOrder', 'arguments' => [], 'context' => [], 'data' => $this->popupData()]]);

        $this->assertSame(0, Order::query()->count());
    }
}
