<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\RelationManagers\SamplesRelationManager;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderSample;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A wholesale customer who confirms an order from the office or by phone, pays an advance and wants a sample: the sample is
 * recorded under the order (owner requests 2026-11-28 and 2026-11-29). A product picked from the list leaves stock and its cost
 * is a cost of the order; a sample sent by courier keeps the courier, tracking and delivery charge.
 */
class OrderSampleTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Sample Co', 'slug' => 'sample-co', 'invoice_prefix' => 'SMP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->withSession(['current_company_id' => $company->getKey()]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $customer = Customer::query()->create(['name' => 'Wholesale Buyer', 'phone' => '01744444444', 'opening_balance' => 0, 'is_active' => true]);
        $this->product = Product::query()->create(['name' => 'Sample Stand', 'sku' => 'SMP-1', 'price' => 100, 'sale_price' => 100, 'cost_price' => 60, 'stock' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE]);
        StockMovement::query()->create(['product_id' => $this->product->getKey(), 'type' => 'opening', 'quantity' => 10]);
        $this->order = Order::query()->create(['customer_id' => $customer->getKey(), 'status' => Order::STATUS_DRAFT]);
    }

    private function manager()
    {
        return Livewire::test(SamplesRelationManager::class, ['ownerRecord' => $this->order, 'pageClass' => EditOrder::class]);
    }

    /** @return array<string, mixed> */
    private function data(array $override = []): array
    {
        return [
            'given_on' => now()->toDateString(),
            'handed_over' => OrderSample::HANDED_OVER_OFFICE,
            'items' => [['product_id' => $this->product->getKey(), 'name' => '', 'quantity' => 2]],
            'taken_by' => 'Driver Karim',
            'note' => 'Wants to check the colour first.',
            ...$override,
        ];
    }

    private function stock(): int
    {
        return (int) $this->product->fresh()->stock;
    }

    private function sentData(array $override = []): array
    {
        return $this->data([
            'handed_over' => OrderSample::HANDED_OVER_SENT,
            'courier_name' => 'Steadfast',
            'tracking_id' => 'SF-123456',
            'tracking_link' => 'https://example.com/track/SF-123456',
            'charge_paid_by' => OrderSample::PAID_BY_SHOP,
            'delivery_charge' => 120,
            ...$override,
        ]);
    }

    public function test_a_sample_is_recorded_under_the_order(): void
    {
        $this->manager()
            ->callTableAction('create', data: $this->data())
            ->assertHasNoTableActionErrors();

        $sample = $this->order->samples()->sole();
        $this->assertSame(OrderSample::HANDED_OVER_OFFICE, $sample->handed_over);
        $this->assertSame('Driver Karim', $sample->taken_by);
        $this->assertSame($this->order->company_id, $sample->company_id);
        $this->assertNotNull($sample->recorded_by);
        $this->assertSame([['product_id' => $this->product->getKey(), 'name' => 'Sample Stand', 'quantity' => 2]], $sample->items);
        $this->assertSame('Sample Stand × 2', $sample->itemsText());
    }

    public function test_a_product_in_the_sample_leaves_stock(): void
    {
        $this->assertSame(10, $this->stock());

        $this->manager()->callTableAction('create', data: $this->data());

        $this->assertSame(8, $this->stock());
        $movement = StockMovement::query()->where('reference_type', OrderSample::class)->sole();
        $this->assertSame('sale', $movement->type);
        $this->assertSame(2, $movement->quantity);
    }

    public function test_the_cost_of_the_products_is_booked_on_the_order(): void
    {
        $this->manager()->callTableAction('create', data: $this->data());

        $cost = $this->order->costs()->where('cost_head', OrderCost::HEAD_SAMPLE_GOODS)->sole();
        $this->assertSame(120.0, (float) $cost->amount);
        $this->assertSame(120.0, (float) $this->order->samples()->sole()->goods_cost);
    }

    public function test_a_line_typed_by_name_is_only_recorded(): void
    {
        $this->manager()
            ->callTableAction('create', data: $this->data(['items' => [['product_id' => null, 'name' => 'Brochure set', 'quantity' => 1]]]))
            ->assertHasNoTableActionErrors();

        $this->assertSame([['product_id' => null, 'name' => 'Brochure set', 'quantity' => 1]], $this->order->samples()->sole()->items);
        $this->assertSame(10, $this->stock());
        $this->assertSame(0, $this->order->costs()->count());
    }

    public function test_a_line_needs_a_product_or_a_name(): void
    {
        $this->manager()
            ->callTableAction('create', data: $this->data(['items' => [['product_id' => null, 'name' => '', 'quantity' => 1]]]))
            ->assertHasTableActionErrors(['items.0.name']);

        $this->assertSame(0, $this->order->samples()->count());
    }

    public function test_a_sample_the_stock_cannot_cover_is_refused_and_nothing_is_saved(): void
    {
        $this->manager()
            ->callTableAction('create', data: $this->data(['items' => [['product_id' => $this->product->getKey(), 'name' => '', 'quantity' => 11]]]))
            ->assertNotified(__('The sample could not be saved'));

        $this->assertSame(0, $this->order->samples()->count());
        $this->assertSame(10, $this->stock());
        $this->assertSame(0, $this->order->costs()->count());
    }

    public function test_a_sample_moves_no_money(): void
    {
        $this->manager()->callTableAction('create', data: $this->sentData());

        $this->assertSame(0.0, (float) $this->order->fresh()->paid_amount);
        $this->assertSame(0, $this->order->payments()->count());
    }

    public function test_a_sample_sent_by_courier_keeps_the_courier_the_tracking_and_the_shops_charge_as_an_order_cost(): void
    {
        $this->manager()
            ->callTableAction('create', data: $this->sentData())
            ->assertHasNoTableActionErrors();

        $sample = $this->order->samples()->sole();
        $this->assertTrue($sample->wasSent());
        $this->assertSame('Steadfast', $sample->courier_name);
        $this->assertSame('SF-123456', $sample->tracking_id);
        $this->assertSame('https://example.com/track/SF-123456', $sample->tracking_link);
        $this->assertSame(OrderSample::PAID_BY_SHOP, $sample->charge_paid_by);

        $delivery = $this->order->costs()->where('cost_head', OrderCost::HEAD_SAMPLE_DELIVERY)->sole();
        $this->assertSame(120.0, (float) $delivery->amount);
        $this->assertSame($delivery->getKey(), $sample->delivery_cost_id);
    }

    public function test_a_delivery_charge_the_customer_paid_is_only_recorded(): void
    {
        $this->manager()->callTableAction('create', data: $this->sentData(['charge_paid_by' => OrderSample::PAID_BY_CUSTOMER]));

        $sample = $this->order->samples()->sole();
        $this->assertSame(120.0, (float) $sample->delivery_charge);
        $this->assertNull($sample->delivery_cost_id);
        $this->assertSame(0, $this->order->costs()->where('cost_head', OrderCost::HEAD_SAMPLE_DELIVERY)->count());
    }

    public function test_a_charge_needs_an_amount(): void
    {
        $this->manager()
            ->callTableAction('create', data: $this->sentData(['delivery_charge' => null]))
            ->assertHasTableActionErrors(['delivery_charge']);

        $this->assertSame(0, $this->order->samples()->count());
    }

    public function test_a_sample_taken_from_the_office_drops_courier_fields_and_charges(): void
    {
        $this->manager()->callTableAction('create', data: $this->sentData(['handed_over' => OrderSample::HANDED_OVER_OFFICE]));

        $sample = $this->order->samples()->sole();
        $this->assertNull($sample->courier_name);
        $this->assertNull($sample->tracking_id);
        $this->assertSame(OrderSample::PAID_BY_NONE, $sample->charge_paid_by);
        $this->assertSame(0.0, (float) $sample->delivery_charge);
        $this->assertSame(0, $this->order->costs()->where('cost_head', OrderCost::HEAD_SAMPLE_DELIVERY)->count());
    }

    public function test_changing_a_sample_gives_back_and_books_stock_and_costs_again(): void
    {
        $this->manager()->callTableAction('create', data: $this->sentData());
        $sample = $this->order->samples()->sole();
        $this->assertSame(8, $this->stock());

        $this->manager()
            ->callTableAction('edit', $sample, data: $this->sentData(['items' => [['product_id' => $this->product->getKey(), 'name' => 'Sample Stand', 'quantity' => 5]], 'delivery_charge' => 80]))
            ->assertHasNoTableActionErrors();

        $this->assertSame(5, $this->stock());
        $this->assertSame(1, StockMovement::query()->where('reference_type', OrderSample::class)->count());
        $this->assertSame(300.0, (float) $this->order->costs()->where('cost_head', OrderCost::HEAD_SAMPLE_GOODS)->sole()->amount);
        $this->assertSame(80.0, (float) $this->order->costs()->where('cost_head', OrderCost::HEAD_SAMPLE_DELIVERY)->sole()->amount);

        $this->manager()->callTableAction('edit', $sample->fresh(), data: $this->data(['handed_over' => OrderSample::HANDED_OVER_OTHER]));

        $this->assertSame(8, $this->stock());
        $this->assertSame(0, $this->order->costs()->where('cost_head', OrderCost::HEAD_SAMPLE_DELIVERY)->count());
    }

    public function test_delete_asks_for_the_name_and_gives_the_stock_and_costs_back_and_restore_takes_them_again(): void
    {
        $this->manager()->callTableAction('create', data: $this->sentData());
        $sample = $this->order->samples()->sole();
        $this->assertSame(8, $this->stock());

        $this->manager()->callTableAction('delete', $sample, data: ['confirmation' => 'Sample #'.$sample->getKey()]);

        $this->assertSoftDeleted($sample);
        $this->assertSame(10, $this->stock());
        $this->assertSame(0, $this->order->costs()->count());

        $this->manager()
            ->set('showTrash', true)
            ->callTableAction('restore', OrderSample::withTrashed()->find($sample->getKey()));

        $this->assertNull(OrderSample::withTrashed()->find($sample->getKey())->deleted_at);
        $this->assertSame(8, $this->stock());
        $this->assertSame(2, $this->order->costs()->count());
    }

    public function test_a_sample_cannot_be_restored_while_the_stock_is_short(): void
    {
        $this->manager()->callTableAction('create', data: $this->data(['items' => [['product_id' => $this->product->getKey(), 'name' => '', 'quantity' => 8]]]));
        $sample = $this->order->samples()->sole();
        $this->manager()->callTableAction('delete', $sample, data: ['confirmation' => 'Sample #'.$sample->getKey()]);

        // The 10 pieces are sold meanwhile; only 2 are left for the 8 of the sample.
        StockMovement::query()->create(['product_id' => $this->product->getKey(), 'type' => 'sale', 'quantity' => 8]);

        $this->manager()
            ->set('showTrash', true)
            ->callTableAction('restore', OrderSample::withTrashed()->find($sample->getKey()))
            ->assertNotified(__('The sample could not be saved'));

        $this->assertNotNull(OrderSample::withTrashed()->find($sample->getKey())->deleted_at);
        $this->assertSame(2, $this->stock());
    }

    public function test_a_role_without_the_sales_delete_permission_cannot_delete_or_restore(): void
    {
        $this->manager()->callTableAction('create', data: $this->data());
        $sample = $this->order->samples()->sole();

        $this->actingAs(User::factory()->create(['role' => 'inventory_staff', 'is_active' => true]));

        $this->assertFalse(auth()->user()->can('delete', $sample));
        $this->assertFalse(auth()->user()->can('restore', $sample));
        $this->assertFalse(auth()->user()->can('forceDelete', $sample));
    }

    public function test_the_samples_are_listed_on_the_order_page_with_the_courier_and_tracking(): void
    {
        $this->manager()->callTableAction('create', data: $this->sentData());

        $this->manager()
            ->assertCanSeeTableRecords($this->order->samples)
            ->assertSee('Sample Stand × 2')
            ->assertSee('Driver Karim')
            ->assertSee('Steadfast')
            ->assertSee('SF-123456')
            ->assertSee('https://example.com/track/SF-123456', false);
    }
}
