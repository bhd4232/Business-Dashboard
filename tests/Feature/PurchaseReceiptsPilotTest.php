<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Product;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseReceiptsPilotTest extends TestCase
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
            'name' => 'Receipt Pilot Co', 'slug' => 'receipt-pilot-co', 'invoice_prefix' => 'RPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->supplier = Supplier::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Receipt Supplier', 'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Receipt Product', 'sku' => 'RECEIPT-PRODUCT',
            'price' => 500, 'sale_price' => 600, 'cost_price' => 350, 'stock' => 100,
            'reorder_level' => 1, 'unit' => 'pcs', 'is_active' => true,
        ]);
    }

    private function receipt(): PurchaseReceipt
    {
        $receipt = PurchaseReceipt::query()->create([
            'company_id' => $this->company->getKey(),
            'supplier_id' => $this->supplier->getKey(),
            'received_on' => now()->toDateString(),
            'reference' => 'Challan 1',
            'books_stock' => false,
            'note' => 'Pilot receipt',
        ]);

        PurchaseReceiptItem::query()->create([
            'company_id' => $this->company->getKey(),
            'purchase_receipt_id' => $receipt->getKey(),
            'product_id' => $this->product->getKey(),
            'cartons' => 1,
            'pcs_per_carton' => 10,
            'quantity' => 10,
            'unit_cost' => 350,
        ]);

        return $receipt->fresh();
    }

    public function test_receipts_list_has_compact_rows_and_phone_cards(): void
    {
        $receipt = $this->receipt();

        $this->get('/admin/purchasing/purchase-receipts')
            ->assertOk()
            ->assertSee($receipt->receipt_number)
            ->assertSee('Receipt Supplier')
            ->assertSee('Challan 1')
            ->assertSee('zz-list-page')
            ->assertSee('zz-receipt-card', false);
    }

    public function test_receipt_view_and_form_pages_use_the_shared_cards(): void
    {
        $receipt = $this->receipt();

        $this->get('/admin/purchasing/purchase-receipts/'.$receipt->getKey())
            ->assertOk()
            ->assertSee($receipt->receipt_number)
            ->assertSee('Goods Received')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/purchasing/purchase-receipts/create')
            ->assertOk()
            ->assertSee('Receipt')
            ->assertSee('Goods Received')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/purchasing/purchase-receipts/'.$receipt->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }
}
