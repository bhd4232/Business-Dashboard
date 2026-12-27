<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Support\OrderFormData;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-05: the new-order and edit-order pages redesigned (top card with live status and totals, item
 * cards, a side column with totals / payment / live summary). Field names and saving rules are the same as the old form.
 */
class OrderFormRedesignTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $earbuds;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create(['name' => 'Redesign Co', 'slug' => 'redesign-co', 'invoice_prefix' => 'RDC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->id]);

        $this->customer = Customer::query()->create(['name' => 'Rahim Uddin', 'phone' => '01711000000', 'address' => 'Dhaka', 'is_active' => true]);
        $this->earbuds = Product::query()->create(['name' => 'Wireless Earbuds Pro', 'sku' => 'WE-1', 'price' => 900, 'sale_price' => 900, 'cost_price' => 600, 'stock' => 20, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE]);
    }

    public function test_the_new_order_page_shows_the_columns_the_item_table_and_the_phone_footer(): void
    {
        Livewire::test(CreateOrder::class)
            ->assertSuccessful()
            // The top card only repeated the form on a new order; the edit page keeps it.
            ->assertDontSee('zz-pe-head', false)
            ->assertSee('Customer')
            ->assertSee('Items')
            ->assertSee('fi-fo-table-repeater', false)
            ->assertSee('Delivery')
            ->assertSee('More options')
            ->assertSee('RDC-')
            ->assertSee('Totals')
            ->assertSee('Payment')
            ->assertSee('Create order')
            ->assertSee('zz-pe-side', false)
            ->assertSee('zz-pe-footer', false)
            ->assertSee('zz-pf-customer', false)
            ->assertSee('zz-pf-items', false)
            ->assertSee('zz-pf-totals', false)
            ->assertSee('zz-pf-payment', false);
    }

    public function test_the_summary_follows_the_form(): void
    {
        $page = Livewire::test(CreateOrder::class)->set('data.customer_id', $this->customer->id);
        $itemKey = array_key_first($page->get('data.items'));

        $page->set("data.items.{$itemKey}.product_id", $this->earbuds->id)
            ->set("data.items.{$itemKey}.quantity", 2)
            ->set('data.shipping_fee', 100)
            ->set('data.paid_amount', 500)
            ->assertSee('Rahim Uddin')
            ->assertSee('1 items')
            ->assertSee('2 pcs')
            ->assertSee('1,900')
            ->assertSee('1,400')
            ->assertSee('26% paid')
            ->assertSee('zz-pf-picked', false)
            ->assertSee('01711000000')
            ->assertSee('Dhaka');
    }

    public function test_a_new_order_is_still_created_from_the_redesigned_form(): void
    {
        $page = Livewire::test(CreateOrder::class)->set('data.customer_id', $this->customer->id);
        $itemKey = array_key_first($page->get('data.items'));

        $page->set("data.items.{$itemKey}.product_id", $this->earbuds->id)
            ->set("data.items.{$itemKey}.quantity", 2)
            ->call('create')
            ->assertHasNoFormErrors();

        $order = Order::query()->latest('id')->first();
        $this->assertSame('1800.00', $order->total_amount);
        $this->assertSame(2, (int) $order->items()->sum('quantity'));
    }

    public function test_the_edit_page_shows_the_order_in_the_top_card_and_saves(): void
    {
        $order = Order::query()->create(['customer_id' => $this->customer->id, 'status' => 'draft', 'source' => 'admin']);
        $order->items()->create(['product_id' => $this->earbuds->id, 'quantity' => 1, 'unit_price' => 900]);

        Livewire::test(EditOrder::class, ['record' => $order->getKey()])
            ->assertSuccessful()
            ->assertSee('zz-pe-head', false)
            ->assertSee($order->order_number)
            ->assertSee('Rahim Uddin')
            ->assertSee('Wireless Earbuds Pro')
            ->assertSee('Save changes')
            ->fillForm(['note' => 'Call before delivery'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Call before delivery', $order->fresh()->note);
    }

    public function test_the_summary_numbers_follow_the_form_rules(): void
    {
        $summary = OrderFormData::summary([
            'items' => [
                ['product_id' => $this->earbuds->id, 'quantity' => 2, 'unit_price' => 900],
                ['product_id' => null, 'quantity' => 5, 'unit_price' => 100],
            ],
            'discount' => 100,
            'vat' => 50,
            'shipping_fee' => 100,
            'paid_amount' => 500,
        ]);

        $this->assertSame(1, $summary['itemCount']);
        $this->assertSame(2, $summary['pieces']);
        $this->assertSame(1850.0, $summary['totalRaw']);
        $this->assertSame(1350.0, $summary['dueRaw']);
        $this->assertSame(27, $summary['paidPercent']);
        $this->assertSame('Wireless Earbuds Pro · WE-1', OrderFormData::productLabel($this->earbuds));
    }
}
