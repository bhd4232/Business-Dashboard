<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchasesPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Purchase Pilot Co', 'slug' => 'purchase-pilot-co', 'invoice_prefix' => 'PPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->supplier = Supplier::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Pilot Supplier', 'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Pilot Warehouse', 'code' => 'PILOT', 'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Pilot Product', 'sku' => 'PILOT-PRODUCT',
            'price' => 100, 'sale_price' => 120, 'cost_price' => 80, 'stock' => 10,
            'reorder_level' => 1, 'unit' => 'pcs', 'is_active' => true,
        ]);
    }

    private function purchase(string $status = 'draft'): Purchase
    {
        $purchase = Purchase::query()->create([
            'company_id' => $this->company->getKey(),
            'supplier_id' => $this->supplier->getKey(),
            'warehouse_id' => $this->warehouse->getKey(),
            'purchase_date' => now()->toDateString(),
            'status' => $status,
        ]);

        PurchaseItem::query()->create([
            'company_id' => $this->company->getKey(),
            'purchase_id' => $purchase->getKey(),
            'product_id' => $this->product->getKey(),
            'quantity' => 5,
            'unit_cost' => 80,
        ]);

        return $purchase->fresh();
    }

    public function test_purchases_list_has_kpis_tabs_compact_rows_and_phone_cards(): void
    {
        $draft = $this->purchase('draft');
        $received = $this->purchase('received');

        $this->get('/admin/purchasing/purchases')
            ->assertOk()
            ->assertSee('Open purchases')
            ->assertSee('Received this month')
            ->assertSee('Owed to suppliers')
            ->assertSee('Landed cost pending')
            ->assertSee('In transit')
            ->assertSee($draft->purchase_number)
            ->assertSee($received->purchase_number)
            ->assertSee('zz-list-page')
            ->assertSee('zz-purchase-card', false);
    }

    public function test_purchase_view_create_and_edit_pages_keep_the_approved_cards(): void
    {
        $purchase = $this->purchase();

        $this->get('/admin/purchasing/purchases/'.$purchase->getKey())
            ->assertOk()
            ->assertSee($purchase->purchase_number)
            ->assertSee('Import progress')
            ->assertSee('zz-pv-band', false)
            ->assertSee('zz-pv-side', false);

        $this->get('/admin/purchasing/purchases/create')
            ->assertOk()
            ->assertSee('Create Purchase')
            ->assertSee('Supplier')
            ->assertSee('Next');

        $this->get('/admin/purchasing/purchases/'.$purchase->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pe-page', false);
    }

    public function test_purchase_trash_uses_the_shared_list_and_restore_action(): void
    {
        $purchase = $this->purchase();
        $purchase->delete();

        $this->get('/admin/purchasing/purchases/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-purchase-card', false)
            ->assertSee($purchase->purchase_number)
            ->assertSee('Restore');
    }
}
