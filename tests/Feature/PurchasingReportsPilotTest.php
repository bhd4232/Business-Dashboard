<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\Supplier;
use App\Models\SupplierAccountAdjustment;
use App\Models\SupplierImport;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchasingReportsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Purchasing Report Co', 'slug' => 'purchasing-report-co', 'invoice_prefix' => 'PRC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    public function test_supplier_imports_use_the_ledger_list_and_phone_cards(): void
    {
        SupplierImport::query()->create([
            'company_id' => $this->company->getKey(),
            'user_id' => $this->user->getKey(),
            'source' => 'alibaba',
            'source_url' => 'https://www.alibaba.com/product-detail/pilot-capture.html',
            'title' => 'Pilot captured panjabi',
            'payload' => ['items' => [['title' => 'Pilot captured panjabi', 'price' => 610, 'moq' => 120]]],
            'status' => SupplierImport::STATUS_PENDING,
        ]);

        $this->get('/admin/purchasing/supplier-imports')
            ->assertOk()
            ->assertSee('Pilot captured panjabi')
            ->assertSee('zz-list-page')
            ->assertSee('zz-si-card', false)
            ->assertSee('Review &amp; import', false);
    }

    public function test_account_entries_use_the_ledger_list_and_phone_cards(): void
    {
        $supplier = $this->supplier();

        SupplierAccountAdjustment::query()->create([
            'company_id' => $this->company->getKey(),
            'supplier_id' => $supplier->getKey(),
            'entry_date' => '2026-11-12',
            'type' => SupplierAccountAdjustment::TYPE_CASH,
            'amount' => 25000,
            'note' => 'Pilot cash entry',
        ]);

        $this->get('/admin/purchasing/supplier-account-adjustments')
            ->assertOk()
            ->assertSee('Pilot cash entry')
            ->assertSee('New Account Entry')
            ->assertSee('zz-list-page')
            ->assertSee('zz-sae-card', false);
    }

    public function test_account_entries_trash_keeps_the_ledger_and_phone_cards(): void
    {
        $entry = SupplierAccountAdjustment::query()->create([
            'company_id' => $this->company->getKey(),
            'supplier_id' => $this->supplier()->getKey(),
            'entry_date' => '2026-11-12',
            'type' => SupplierAccountAdjustment::TYPE_SHIPPING,
            'amount' => 4800,
            'note' => 'Pilot deleted entry',
        ]);
        $entry->delete();

        $this->get('/admin/purchasing/supplier-account-adjustments/trash')
            ->assertOk()
            ->assertSee('Pilot deleted entry')
            ->assertSee('zz-list-page')
            ->assertSee('zz-sae-card', false)
            ->assertSee('Restore');
    }

    public function test_supplier_report_uses_the_filter_bar_and_stat_tiles(): void
    {
        [$supplier, $product] = [$this->supplier(), $this->product()];

        $purchase = Purchase::query()->create([
            'company_id' => $this->company->getKey(),
            'supplier_id' => $supplier->getKey(),
            'purchase_date' => '2026-11-10',
            'status' => 'received',
        ]);
        PurchaseItem::query()->create([
            'purchase_id' => $purchase->getKey(),
            'product_id' => $product->getKey(),
            'quantity' => 120,
            'unit_cost' => 620,
        ]);

        $this->get('/admin/reports/supplier-report?supplier='.$supplier->getKey().'&date_from=2026-11-01&date_to=2026-12-06')
            ->assertOk()
            ->assertSee('zz-report-detail-page')
            ->assertSee('zz-sr-filter', false)
            ->assertSee('zz-sr-kpis', false)
            ->assertSee('Purchase dates')
            ->assertSee('Products overview')
            ->assertSee($product->name);
    }

    public function test_supplier_product_account_uses_the_warm_report_surface(): void
    {
        [$supplier, $product] = [$this->supplier(), $this->product()];

        $receipt = PurchaseReceipt::query()->create([
            'company_id' => $this->company->getKey(),
            'supplier_id' => $supplier->getKey(),
            'received_on' => '2026-11-10',
        ]);
        PurchaseReceiptItem::query()->create([
            'purchase_receipt_id' => $receipt->getKey(),
            'product_id' => $product->getKey(),
            'quantity' => 20,
            'unit_cost' => 620,
        ]);

        $this->get('/admin/reports/supplier-product-account?supplier='.$supplier->getKey().'&product='.$product->getKey().'&as_of=2026-12-06')
            ->assertOk()
            ->assertSee('zz-report-detail-page')
            ->assertSee('zz-sa-page', false)
            ->assertSee('zz-sa-fact', false)
            ->assertSee('This product in the account')
            ->assertSee('1. Goods received')
            ->assertSee('Back to supplier account');
    }

    private function supplier(): Supplier
    {
        return Supplier::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Supplies',
            'opening_balance' => 0,
            'is_active' => true,
        ]);
    }

    private function product(): Product
    {
        return Product::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Product',
            'sku' => 'PILOT-'.uniqid(),
            'unit' => 'pcs',
            'cost_price' => 620,
            'sale_price' => 1250,
            'price' => 1250,
            'stock' => 0,
            'reorder_level' => 0,
            'is_active' => true,
        ]);
    }
}
