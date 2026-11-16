<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderItem;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierOrdersPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Supplier $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Supplier Order Pilot Co', 'slug' => 'supplier-order-pilot-co', 'invoice_prefix' => 'SOP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->supplier = Supplier::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Order Supplier', 'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Order Product', 'sku' => 'ORDER-PRODUCT',
            'price' => 500, 'sale_price' => 700, 'cost_price' => 400, 'stock' => 100,
            'reorder_level' => 1, 'unit' => 'pcs', 'is_active' => true,
        ]);
    }

    private function order(): SupplierOrder
    {
        $order = SupplierOrder::query()->create([
            'company_id' => $this->company->getKey(),
            'supplier_id' => $this->supplier->getKey(),
            'order_date' => now()->toDateString(),
            'customer_name' => 'Pilot Customer',
            'customer_phone' => '01711110000',
            'status' => SupplierOrder::STATUS_OPEN,
            'advance_amount' => 500,
            'advance_collected_by' => SupplierOrder::COLLECTED_BY_SUPPLIER,
            'books_stock' => false,
        ]);
        SupplierOrderItem::query()->create([
            'company_id' => $this->company->getKey(), 'supplier_order_id' => $order->getKey(),
            'product_id' => $this->product->getKey(), 'quantity' => 5,
            'unit_price' => 700, 'supplier_unit_cost' => 400,
        ]);

        return $order->fresh();
    }

    public function test_supplier_orders_list_has_compact_rows_and_phone_cards(): void
    {
        $order = $this->order();

        $this->get('/admin/purchasing/supplier-orders')
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Order Supplier')
            ->assertSee('Pilot Customer')
            ->assertSee('zz-list-page')
            ->assertSee('zz-supplier-order-card', false);
    }

    public function test_supplier_order_view_and_form_pages_use_the_shared_cards(): void
    {
        $order = $this->order();

        $this->get('/admin/purchasing/supplier-orders/'.$order->getKey())
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Goods')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/purchasing/supplier-orders/create')
            ->assertOk()
            ->assertSee('Order')
            ->assertSee('Goods')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/purchasing/supplier-orders/'.$order->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }
}
