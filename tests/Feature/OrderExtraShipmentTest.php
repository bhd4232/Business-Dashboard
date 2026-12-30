<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\RelationManagers\ExtraShipmentsRelationManager;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderExtraShipment;
use App\Models\Product;
use App\Models\ResellerDepositEntry;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\OrderExtraShipmentService;
use App\Services\ResellerOwnCourierService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-15: a record, under the order, of what was sent to the customer afterwards (a missing item,
 * a bag, a gift) with the delivery charge, who paid it and photo / video proof.
 */
class OrderExtraShipmentTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $staff;

    private Customer $buyer;

    private Product $bag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Extra Co', 'slug' => 'extra-co', 'invoice_prefix' => 'EXT', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->staff = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->staff);
        $this->buyer = Customer::query()->create(['name' => 'Rahim', 'phone' => '01711234567', 'opening_balance' => 0, 'is_active' => true]);
        $this->bag = Product::query()->create([
            'name' => 'Carry Bag', 'sku' => 'BAG-1', 'price' => 50, 'sale_price' => 50, 'cost_price' => 20, 'stock' => 0,
            'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
        StockMovement::query()->create([
            'company_id' => $this->company->id, 'product_id' => $this->bag->id, 'type' => 'opening', 'quantity' => 10, 'note' => 'start',
        ]);
    }

    private function order(array $extra = []): Order
    {
        return Order::query()->create([
            'customer_id' => $this->buyer->id, 'customer_name' => 'Rahim', 'status' => Order::STATUS_DRAFT,
            'source' => Order::SOURCE_ADMIN, ...$extra,
        ]);
    }

    private function data(array $extra = []): array
    {
        return [
            'reason' => OrderExtraShipment::REASON_ACCESSORY,
            'items' => [['product_id' => $this->bag->id, 'name' => '', 'quantity' => 2]],
            'charge_paid_by' => OrderExtraShipment::PAID_BY_NONE,
            'proofs' => ['companies/x/public/extra-shipment-proofs/a.jpg'],
            ...$extra,
        ];
    }

    public function test_it_records_the_items_and_takes_a_picked_product_out_of_stock(): void
    {
        $order = $this->order();

        $shipment = app(OrderExtraShipmentService::class)->record($order, $this->data(), $this->staff);

        $this->assertSame('2 × Carry Bag', $shipment->itemsText());
        $this->assertSame([['path' => 'companies/x/public/extra-shipment-proofs/a.jpg', 'type' => 'image']], $shipment->proofs);
        $this->assertEquals(8, StockMovement::query()->where('product_id', $this->bag->id)->get()->sum(fn ($m) => $m->type === 'opening' ? $m->quantity : -$m->quantity));
        $this->assertSame(1, $order->extraShipments()->count());
    }

    public function test_proof_and_items_are_required(): void
    {
        $order = $this->order();
        $service = app(OrderExtraShipmentService::class);

        try {
            $service->record($order, $this->data(['proofs' => []]), $this->staff);
            $this->fail('A record without proof was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('proofs', $e->errors());
        }

        try {
            $service->record($order, $this->data(['items' => []]), $this->staff);
            $this->fail('A record without items was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        $this->assertSame(0, OrderExtraShipment::query()->count());
    }

    public function test_a_charge_the_customer_paid_is_only_recorded(): void
    {
        $order = $this->order();

        $shipment = app(OrderExtraShipmentService::class)->record($order, $this->data([
            'charge_paid_by' => OrderExtraShipment::PAID_BY_CUSTOMER, 'delivery_charge' => 80,
        ]), $this->staff);

        $this->assertEquals(80, $shipment->delivery_charge);
        $this->assertSame(0, $order->costs()->count());
    }

    public function test_a_charge_we_paid_becomes_an_order_cost(): void
    {
        $order = $this->order();

        $shipment = app(OrderExtraShipmentService::class)->record($order, $this->data([
            'charge_paid_by' => OrderExtraShipment::PAID_BY_SHOP, 'delivery_charge' => 100,
        ]), $this->staff);

        $cost = $order->costs()->first();
        $this->assertSame(OrderCost::HEAD_EXTRA_SHIPMENT, $cost->cost_head);
        $this->assertEquals(100, $cost->amount);
        $this->assertSame($cost->id, $shipment->order_cost_id);
    }

    public function test_on_a_reseller_order_the_charge_we_paid_comes_out_of_the_resellers_balance(): void
    {
        $reseller = Customer::query()->create([
            'name' => 'Rina', 'phone' => '01911111111', 'reseller_status' => 'approved', 'reseller_slug' => 'rina',
            'business_name' => 'Rina Shop', 'is_active' => true, 'opening_balance' => 0,
        ]);
        $order = $this->order(['reseller_customer_id' => $reseller->id]);
        $service = app(ResellerOwnCourierService::class);
        $before = $service->depositBalance($reseller);

        $shipment = app(OrderExtraShipmentService::class)->record($order, $this->data([
            'charge_paid_by' => OrderExtraShipment::PAID_BY_SHOP, 'delivery_charge' => 120,
        ]), $this->staff);

        $this->assertEquals($before - 120, $service->depositBalance($reseller));
        $this->assertEquals(120, $shipment->reseller_charged);
        $this->assertSame(0, $order->costs()->count());
        $this->assertSame(ResellerDepositEntry::TYPE_EXTRA_SHIPMENT, ResellerDepositEntry::query()->where('customer_id', $reseller->id)->value('type'));
    }

    public function test_a_video_proof_is_told_from_a_photo(): void
    {
        $shipment = app(OrderExtraShipmentService::class)->record($this->order(), $this->data([
            'proofs' => ['a/b/pack.mp4', 'a/b/box.JPG'],
        ]), $this->staff);

        $this->assertSame(['video', 'image'], array_column($shipment->proofs, 'type'));
    }

    public function test_a_record_can_be_changed_before_delivery_and_its_stock_cost_and_balance_follow(): void
    {
        $order = $this->order();
        $service = app(OrderExtraShipmentService::class);
        $shipment = $service->record($order, $this->data(['charge_paid_by' => OrderExtraShipment::PAID_BY_SHOP, 'delivery_charge' => 100]), $this->staff);
        $stock = fn () => StockMovement::query()->where('product_id', $this->bag->id)->get()->sum(fn ($m) => $m->type === 'opening' ? $m->quantity : -$m->quantity);
        $this->assertEquals(8, $stock());

        $service->update($shipment, $this->data([
            'items' => [['product_id' => $this->bag->id, 'name' => '', 'quantity' => 3]],
            'charge_paid_by' => OrderExtraShipment::PAID_BY_SHOP, 'delivery_charge' => 60,
        ]), $this->staff);

        $this->assertEquals(7, $stock());
        $this->assertSame(1, $order->costs()->count());
        $this->assertEquals(60, $order->costs()->first()->amount);
        $this->assertSame('3 × Carry Bag', $shipment->fresh('items')->itemsText());

        $service->update($shipment->fresh(), $this->data(['charge_paid_by' => OrderExtraShipment::PAID_BY_CUSTOMER, 'delivery_charge' => 60]), $this->staff);
        $this->assertSame(0, $order->costs()->count());
        $this->assertEquals(8, $stock());
    }

    public function test_changing_a_reseller_orders_record_corrects_the_balance_and_a_delivered_order_is_locked(): void
    {
        $reseller = Customer::query()->create([
            'name' => 'Rina', 'phone' => '01911111111', 'reseller_status' => 'approved', 'reseller_slug' => 'rina',
            'business_name' => 'Rina Shop', 'is_active' => true, 'opening_balance' => 0,
        ]);
        $order = $this->order(['reseller_customer_id' => $reseller->id]);
        $service = app(OrderExtraShipmentService::class);
        $balance = app(ResellerOwnCourierService::class);
        $shipment = $service->record($order, $this->data(['charge_paid_by' => OrderExtraShipment::PAID_BY_SHOP, 'delivery_charge' => 120]), $this->staff);
        $this->assertEquals(-120, $balance->depositBalance($reseller));

        $service->update($shipment, $this->data(['charge_paid_by' => OrderExtraShipment::PAID_BY_SHOP, 'delivery_charge' => 70]), $this->staff);
        $this->assertEquals(-70, $balance->depositBalance($reseller));

        $order->forceFill(['status' => Order::STATUS_COMPLETED])->saveQuietly();
        $this->assertFalse($shipment->fresh('order')->isEditable());
        $this->expectException(ValidationException::class);
        $service->update($shipment->fresh(), $this->data(), $this->staff);
    }

    public function test_the_order_page_lists_the_extra_shipments(): void
    {
        $order = $this->order();
        app(OrderExtraShipmentService::class)->record($order, $this->data(), $this->staff);

        Livewire::test(ExtraShipmentsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->assertCanSeeTableRecords($order->extraShipments)
            ->assertSee('2 × Carry Bag');
    }

    public function test_the_change_form_opens_for_a_saved_record(): void
    {
        $reseller = Customer::query()->create([
            'name' => 'Rina', 'phone' => '01911111111', 'reseller_status' => 'approved', 'reseller_slug' => 'rina',
            'business_name' => 'Rina Shop', 'is_active' => true, 'opening_balance' => 0,
        ]);
        $order = $this->order(['reseller_customer_id' => $reseller->id]);
        $shipment = app(OrderExtraShipmentService::class)->record($order, $this->data(), $this->staff);

        Livewire::test(ExtraShipmentsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => EditOrder::class])
            ->mountAction(TestAction::make('edit')->table($shipment))
            ->assertActionMounted(TestAction::make('edit')->table($shipment));
    }
}
