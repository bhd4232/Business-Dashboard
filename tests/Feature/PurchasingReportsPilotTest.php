<?php

namespace Tests\Feature;

use App\Filament\Pages\SupplierReport;
use App\Filament\Resources\SupplierAccountAdjustments\Pages\ManageSupplierAccountAdjustments;
use App\Filament\Resources\SupplierImports\Pages\ListSupplierImports;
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
use Livewire\Livewire;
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

    public function test_supplier_import_hero_moves_the_highlight_and_filters_the_list(): void
    {
        $this->capture('Pilot waiting capture', SupplierImport::STATUS_PENDING, 'alibaba');
        $this->capture('Pilot imported capture', SupplierImport::STATUS_IMPORTED, '1688');

        Livewire::test(ListSupplierImports::class)
            ->assertSee('zz-atlas-hero', false)
            ->assertSee('All captures')
            ->assertSee('Review queue')
            ->assertSee('zz-atlas-leg is-all is-active', false)
            ->call('selectStatus', 'imported')
            ->assertSet('viewStatus', 'imported')
            ->assertSee('zz-atlas-leg is-imported is-active', false)
            ->assertSee('Pilot imported capture')
            ->assertDontSee('Pilot waiting capture');
    }

    public function test_account_entry_hero_moves_the_highlight_and_filters_types(): void
    {
        $supplier = $this->supplier();

        foreach ([
            [SupplierAccountAdjustment::TYPE_CASH, 'Pilot cash entry', 'CASH-TEST'],
            [SupplierAccountAdjustment::TYPE_SHIPPING, 'Pilot shipping entry', 'SHIP-TEST'],
        ] as [$type, $note, $reference]) {
            SupplierAccountAdjustment::query()->create([
                'company_id' => $this->company->getKey(),
                'supplier_id' => $supplier->getKey(),
                'entry_date' => '2026-11-12',
                'type' => $type,
                'amount' => 4800,
                'note' => $note,
                'external_reference' => $reference,
            ]);
        }

        Livewire::test(ManageSupplierAccountAdjustments::class)
            ->assertSee('zz-atlas-hero', false)
            ->assertSee('Latest entry')
            ->assertSee('zz-atlas-leg is-all is-active', false)
            ->call('selectType', 'shipping')
            ->assertSet('viewType', 'shipping')
            ->assertSee('zz-atlas-leg is-shipping is-active', false)
            ->assertSee('Pilot shipping entry')
            ->assertSee('SHIP-TEST')
            ->assertDontSee('Pilot cash entry');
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

    public function test_supplier_report_uses_the_dossier_workspace(): void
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
            ->assertSee('zz-rband', false)
            ->assertSee('zz-srd-facts', false)
            ->assertSee('zz-srd-rail', false)
            ->assertSee('zz-srd-dossier', false)
            ->assertSee('01 Nov – 06 Dec 2026')
            ->assertSee('Download PDF')
            ->assertSee('Supplier details')
            ->assertSee('Product account')
            ->assertSee('Sold at these prices')
            ->assertSee('Purchases of this product')
            ->assertSee('Stock today')
            ->assertSee('1 purchase')
            ->assertDontSee('1 purchases')
            ->assertSee($product->name);
    }

    public function test_supplier_report_opens_a_purchase_receipt_and_returns_to_the_product(): void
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

        Livewire::test(SupplierReport::class)
            ->set('supplierId', (string) $supplier->getKey())
            ->assertSee('zz-srd-dossier', false)
            ->call('selectPurchase', $purchase->getKey())
            ->assertSee('Purchase record')
            ->assertSee('zz-srd-receipt', false)
            ->assertSee($purchase->purchase_number)
            ->call('showProduct')
            ->assertDontSee('Purchase record')
            ->assertSee('zz-srd-dossier', false);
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

    private function capture(string $title, string $status, string $source): SupplierImport
    {
        return SupplierImport::query()->create([
            'company_id' => $this->company->getKey(),
            'user_id' => $this->user->getKey(),
            'source' => $source,
            'source_url' => 'https://www.alibaba.com/product-detail/'.str()->slug($title).'.html',
            'title' => $title,
            'payload' => ['items' => [['title' => $title, 'price' => 610, 'moq' => 12]]],
            'status' => $status,
        ]);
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
