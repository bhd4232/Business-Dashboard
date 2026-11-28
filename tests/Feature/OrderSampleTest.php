<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\RelationManagers\SamplesRelationManager;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderSample;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A wholesale customer who confirms an order from the office or by phone, pays an advance and wants a sample: the
 * sample is recorded under the order (owner request 2026-11-28). A record only: no stock, no money.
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
        $this->product = Product::query()->create(['name' => 'Sample Stand', 'sku' => 'SMP-1', 'price' => 100, 'sale_price' => 100, 'stock' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE]);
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

    public function test_a_line_can_be_a_typed_name_instead_of_a_product(): void
    {
        $this->manager()
            ->callTableAction('create', data: $this->data(['items' => [['product_id' => null, 'name' => 'Brochure set', 'quantity' => 1]]]))
            ->assertHasNoTableActionErrors();

        $this->assertSame([['product_id' => null, 'name' => 'Brochure set', 'quantity' => 1]], $this->order->samples()->sole()->items);
    }

    public function test_a_line_needs_a_product_or_a_name(): void
    {
        $this->manager()
            ->callTableAction('create', data: $this->data(['items' => [['product_id' => null, 'name' => '', 'quantity' => 1]]]))
            ->assertHasTableActionErrors(['items.0.name']);

        $this->assertSame(0, $this->order->samples()->count());
    }

    public function test_a_sample_moves_no_stock_and_no_money(): void
    {
        $this->manager()->callTableAction('create', data: $this->data());

        $this->assertSame(0, $this->product->stockMovements()->count());
        $this->assertSame(0.0, (float) $this->order->fresh()->paid_amount);
        $this->assertSame(0, $this->order->payments()->count());
    }

    public function test_a_sample_can_be_changed(): void
    {
        $this->manager()->callTableAction('create', data: $this->data());
        $sample = $this->order->samples()->sole();

        $this->manager()
            ->callTableAction('edit', $sample, data: $this->data(['items' => [['product_id' => $this->product->getKey(), 'name' => 'Sample Stand', 'quantity' => 5]], 'handed_over' => OrderSample::HANDED_OVER_SENT]))
            ->assertHasNoTableActionErrors();

        $sample->refresh();
        $this->assertSame(5, $sample->items[0]['quantity']);
        $this->assertSame(OrderSample::HANDED_OVER_SENT, $sample->handed_over);
    }

    public function test_delete_asks_for_the_name_and_goes_to_trash_and_can_be_restored(): void
    {
        $this->manager()->callTableAction('create', data: $this->data());
        $sample = $this->order->samples()->sole();

        $this->manager()->callTableAction('delete', $sample, data: ['confirmation' => 'Sample #'.$sample->getKey()]);

        $this->assertSoftDeleted($sample);

        $this->manager()
            ->set('showTrash', true)
            ->callTableAction('restore', $sample->fresh() ?? OrderSample::withTrashed()->find($sample->getKey()));

        $this->assertNull(OrderSample::withTrashed()->find($sample->getKey())->deleted_at);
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

    public function test_the_samples_are_listed_on_the_order_page(): void
    {
        $this->manager()->callTableAction('create', data: $this->data());

        $this->manager()
            ->assertCanSeeTableRecords($this->order->samples)
            ->assertSee('Sample Stand × 2')
            ->assertSee('Driver Karim');
    }
}
