<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Company;
use App\Models\Container;
use App\Models\EmailAttachment;
use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\LcFile;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseAttachment;
use App\Models\PurchaseItem;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The import journey (owner decisions 2026-12-10): sea or air steps, one tap moves the LC stage,
 * shipment and container along, a new supplier / item from the purchase form, LC or TT, and the
 * journey's papers (uploaded or saved from an e-mail).
 */
class MobileAppWarehouseJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_an_air_import_follows_the_air_steps_and_only_received_books_stock(): void
    {
        $company = $this->company('Noor');
        $owner = $this->staffOf($company, 'super_admin');
        [$supplier, $product, $warehouse] = $this->basics($company);
        $h = $this->bearer($this->tokenFor($owner));

        $created = $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}", [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => '2026-12-10',
            'status' => Purchase::STATUS_CHINA_PURCHASED,
            'transport_mode' => 'air',
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 100]],
        ], $h)->assertCreated()
            ->assertJsonPath('transport_mode', 'air')
            ->assertJsonPath('flow.2.key', Purchase::STATUS_CHINA_AIRPORT_SHIPPED)
            ->assertJsonPath('flow.3.key', Purchase::STATUS_DHAKA_AIRPORT_ARRIVED)
            ->assertJsonPath('flow.4.key', Purchase::STATUS_CUSTOMS_CLEARED)
            ->assertJsonPath('flow.0.papers', ['pi', 'payment', 'bank_letter', 'lc_copy', 'tt_copy'])
            ->assertJsonPath('flow.1.papers', ['pi', 'bank_letter', 'lc_copy', 'tt_copy', 'factory_documents'])
            ->assertJsonPath('flow.3.papers', ['pl']);
        $id = (int) $created->json('id');
        $advance = fn (string $status) => $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$id}/advance", ['status' => $status], $h);

        // Owner 2026-12-26: a step takes the day it happened; a back-dated one shows the day only.
        $moveUrl = "/api/v1/app/office/warehouse/imports/{$company->id}/{$id}/advance";
        $this->postJson($moveUrl, ['status' => Purchase::STATUS_FACTORY_PICKUP, 'date' => now()->addDay()->toDateString()], $h)->assertStatus(422);
        $this->postJson($moveUrl, ['status' => Purchase::STATUS_FACTORY_PICKUP, 'date' => 'soon'], $h)->assertStatus(422);
        $this->postJson($moveUrl, ['status' => Purchase::STATUS_FACTORY_PICKUP, 'date' => now()->subDays(3)->toDateString()], $h)
            ->assertOk()->assertJsonPath('flow.1.changed_at', now()->subDays(3)->toDateString())->assertJsonPath('needs_bank_copy', true);
        // Owner 2026-12-13: the goods leave the factory only after the bank's LC or TT copy is saved.
        $advance(Purchase::STATUS_CHINA_AIRPORT_SHIPPED)->assertStatus(422);
        // Owner 2026-12-26: not every import has one, so it can be skipped, and the audit log says who did.
        $skip = app(CompanyContext::class)->within($company, fn () => Purchase::query()->create([
            'company_id' => $company->id, 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id,
            'status' => Purchase::STATUS_FACTORY_PICKUP, 'transport_mode' => 'sea',
        ]));
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$skip->id}/advance", [
            'status' => Purchase::STATUS_CHINA_PORT_SHIPPED, 'without_bank_copy' => true,
        ], $h)->assertOk()->assertJsonPath('status', Purchase::STATUS_CHINA_PORT_SHIPPED);
        $this->assertDatabaseHas('audit_logs', ['action' => 'purchase.bank_copy_skipped', 'auditable_id' => $skip->id]);
        // Cancelled, so the in-transit counts checked below stay as they were.
        app(CompanyContext::class)->within($company, fn () => $skip->update(['status' => Purchase::STATUS_CANCELLED]));
        $this->post("/api/v1/app/office/warehouse/imports/{$company->id}/{$id}/attachments", [
            'file' => UploadedFile::fake()->createWithContent('swift.pdf', $this->bankPdf('SWIFT pacs.008 Creditor Name: NINGBO CO.')),
            'kind' => 'tt_copy',
        ], $h)->assertCreated()->assertJsonPath('needs_bank_copy', false);
        // The sea step is not on an air import's path.
        $advance(Purchase::STATUS_CHINA_PORT_SHIPPED)->assertStatus(422);

        foreach ([Purchase::STATUS_CHINA_AIRPORT_SHIPPED, Purchase::STATUS_DHAKA_AIRPORT_ARRIVED, Purchase::STATUS_CUSTOMS_CLEARED, Purchase::STATUS_IN_TRANSIT_TO_WAREHOUSE, Purchase::STATUS_WAREHOUSE_UNLOADED] as $step) {
            $advance($step)->assertOk()->assertJsonPath('status', $step);
            $this->assertSame(0, (int) $product->fresh()->stock, "No stock before Received ({$step}).");
        }

        $advance(Purchase::STATUS_RECEIVED)->assertOk()->assertJsonPath('step_index', 8);
        $this->assertSame(5, (int) $product->fresh()->stock);

        // An air import in transit counts on the Warehouse home.
        $second = app(CompanyContext::class)->within($company, fn () => Purchase::query()->create([
            'company_id' => $company->id, 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id,
            'status' => Purchase::STATUS_DHAKA_AIRPORT_ARRIVED, 'transport_mode' => 'air',
        ]));
        $this->getJson('/api/v1/app/office/warehouse/imports?filter=in_transit', $h)->assertOk()
            ->assertJsonPath('items.0.id', $second->id)
            ->assertJsonPath('items.0.step_index', 4);
    }

    /** Owner request 2026-12-26: the day of a step already done can be corrected. */
    public function test_the_day_of_a_finished_step_can_be_corrected(): void
    {
        $company = $this->company('Dates');
        $h = $this->bearer($this->tokenFor($this->staffOf($company, 'super_admin')));
        $purchase = $this->purchase($company, Purchase::STATUS_FACTORY_PICKUP);
        $url = "/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/step-date";
        $weekAgo = now()->subWeek()->toDateString();

        $this->postJson($url, ['status' => Purchase::STATUS_CHINA_PURCHASED], $h)->assertStatus(422);
        $this->postJson($url, ['status' => Purchase::STATUS_CHINA_PURCHASED, 'date' => now()->addDay()->toDateString()], $h)->assertStatus(422);
        $this->postJson($url, ['status' => Purchase::STATUS_CHITTAGONG_ARRIVED, 'date' => $weekAgo], $h)->assertStatus(422);
        $this->postJson($url, ['status' => Purchase::STATUS_CHINA_PURCHASED, 'date' => $weekAgo, 'note' => 'Bought'], $h)->assertOk()
            ->assertJsonPath('status', Purchase::STATUS_FACTORY_PICKUP)
            ->assertJsonPath('flow.0.date', $weekAgo)
            ->assertJsonPath('flow.0.changed_at', $weekAgo)
            ->assertJsonPath('flow.0.note', 'Bought')
            ->assertJsonPath('flow.0.can_edit', true)
            ->assertJsonPath('flow.1.date', null)
            ->assertJsonPath('flow.2.can_edit', false);
    }

    public function test_sea_or_air_can_change_only_before_the_goods_leave_china(): void
    {
        $company = $this->company('Noor');
        $owner = $this->staffOf($company, 'super_admin');
        $viewer = $this->staffOf($company, 'inventory_staff'); // purchasing.view only
        $purchase = $this->purchase($company, Purchase::STATUS_FACTORY_PICKUP);
        $url = "/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/transport-mode";

        $this->postJson($url, ['transport_mode' => 'air'], $this->bearer($this->tokenFor($viewer)))->assertStatus(403);
        $this->postJson($url, ['transport_mode' => 'boat'], $this->bearer($this->tokenFor($owner)))->assertStatus(422);
        $this->postJson($url, ['transport_mode' => 'air'], $this->bearer($this->tokenFor($owner)))->assertOk()
            ->assertJsonPath('transport_mode', 'air')
            ->assertJsonPath('can_change_mode', true);

        $purchase->update(['status' => Purchase::STATUS_CHINA_AIRPORT_SHIPPED]);
        $this->postJson($url, ['transport_mode' => 'sea'], $this->bearer($this->tokenFor($owner)))->assertStatus(422);
        $this->assertSame('air', $purchase->fresh()->transport_mode);
    }

    public function test_one_tap_moves_the_lc_stage_shipment_and_container_forward_only(): void
    {
        $company = $this->company('Noor', tradePortal: true);
        $owner = $this->staffOf($company, 'super_admin');
        $purchase = $this->purchase($company, Purchase::STATUS_CHINA_PORT_SHIPPED);
        [$lc, $shipment, $container] = app(CompanyContext::class)->within($company, function () use ($company, $purchase): array {
            $lc = LcFile::query()->create(['company_id' => $company->id, 'purchase_id' => $purchase->id, 'stage' => 'lc_opened', 'doc_status' => 'awaiting_docs']);
            $container = Container::query()->create(['company_id' => $company->id, 'container_number' => 'MSKU-1', 'status' => 'booked']);
            $shipment = Shipment::query()->create(['company_id' => $company->id, 'purchase_id' => $purchase->id, 'container_id' => $container->id, 'tracking_number' => 'S-1', 'transport_mode' => 'sea', 'status' => 'booked']);

            return [$lc, $shipment, $container];
        });
        $h = $this->bearer($this->tokenFor($owner));
        $advance = fn (string $status) => $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/advance", ['status' => $status], $h)->assertOk();

        $advance(Purchase::STATUS_CHITTAGONG_ARRIVED);
        $this->assertSame('port_clearance', $lc->fresh()->stage);
        $this->assertSame('customs', $shipment->fresh()->status);
        $this->assertSame('customs', $container->fresh()->status);

        $advance(Purchase::STATUS_CHITTAGONG_UNLOADED);
        $this->assertSame('released', $container->fresh()->status);
        $this->assertSame('port_clearance', $lc->fresh()->stage);

        // Someone already closed the LC by hand: the next taps never move it back.
        $lc->update(['stage' => 'cleared']);
        $advance(Purchase::STATUS_IN_TRANSIT_TO_WAREHOUSE);
        $advance(Purchase::STATUS_WAREHOUSE_UNLOADED);
        $advance(Purchase::STATUS_RECEIVED);
        $this->assertSame('cleared', $lc->fresh()->stage);
        $this->assertSame('received', $shipment->fresh()->status);
        $this->assertNotNull($shipment->fresh()->received_at);
    }

    public function test_new_supplier_and_new_item_from_the_purchase_form_save_like_the_web(): void
    {
        $company = $this->company('Noor');
        $other = $this->company('Other');
        $owner = $this->staffOf($company, 'super_admin');
        $viewer = $this->staffOf($company, 'inventory_staff'); // no purchasing.create
        $stranger = $this->staffOf($other, 'manager');
        [$supplierExisting, $productExisting, $warehouse] = $this->basics($company);
        $category = app(CompanyContext::class)->within($company, fn () => Category::query()->create(['company_id' => $company->id, 'name' => 'Machines', 'slug' => 'machines-'.$company->id, 'is_active' => true]));
        $h = $this->bearer($this->tokenFor($owner));

        $supplierUrl = "/api/v1/app/office/warehouse/suppliers/{$company->id}";
        $this->postJson($supplierUrl, ['name' => 'X', 'opening_balance' => 0], $this->bearer($this->tokenFor($viewer)))->assertStatus(403);
        $this->postJson($supplierUrl, ['name' => 'X', 'opening_balance' => 0], $this->bearer($this->tokenFor($stranger)))->assertStatus(404);
        $this->postJson($supplierUrl, ['opening_balance' => 0], $h)->assertStatus(422);
        $this->postJson($supplierUrl, ['name' => 'X', 'opening_balance' => 0, 'email' => 'not-an-email'], $h)->assertStatus(422);

        $supplierId = (int) $this->postJson($supplierUrl, ['name' => 'Guangzhou Tools', 'company_name' => 'GZ Tools Ltd', 'opening_balance' => 1500], $h)
            ->assertCreated()->assertJsonPath('supplier.name', 'Guangzhou Tools')->json('supplier.id');
        $supplier = Supplier::withoutGlobalScopes()->findOrFail($supplierId);
        $this->assertSame($company->id, (int) $supplier->company_id);
        $this->assertSame('1500.00', (string) $supplier->current_balance);
        $this->assertTrue((bool) $supplier->is_active);

        $productUrl = "/api/v1/app/office/warehouse/products/{$company->id}";
        $item = ['name' => 'Sewing Machine', 'category_id' => $category->id, 'sku' => 'SEW-1', 'unit' => 'pcs', 'cost_price' => 900, 'sale_price' => 1400, 'stock' => 0];
        $this->postJson($productUrl, $item, $this->bearer($this->tokenFor($viewer)))->assertStatus(403);
        $this->postJson($productUrl, ['sku' => $productExisting->sku] + $item, $h)->assertStatus(422); // SKU taken in this company
        $this->postJson($productUrl, ['category_id' => 999999] + $item, $h)->assertStatus(422);
        $productId = (int) $this->postJson($productUrl, $item, $h)->assertCreated()->assertJsonPath('product.sku', 'SEW-1')->json('product.id');

        // Both can be used in a new purchase straight away.
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}", [
            'supplier_id' => $supplierId,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => '2026-12-10',
            'status' => Purchase::STATUS_DRAFT,
            'items' => [['product_id' => $productId, 'quantity' => 2, 'unit_cost' => 900]],
        ], $h)->assertCreated()->assertJsonPath('supplier_name', 'Guangzhou Tools');

        $this->getJson("/api/v1/app/office/warehouse/imports/create-options?company_id={$company->id}", $h)->assertOk()
            ->assertJsonPath('categories.0.name', 'Machines')
            ->assertJsonPath('transport_modes.1.key', 'air');
    }

    public function test_lc_or_tt_and_the_journey_papers(): void
    {
        $company = $this->company('Noor', tradePortal: true);
        $other = $this->company('Other');
        $owner = $this->staffOf($company, 'super_admin');
        $viewer = $this->staffOf($company, 'inventory_staff');
        $stranger = $this->staffOf($other, 'manager');
        $purchase = $this->purchase($company, Purchase::STATUS_CHINA_PURCHASED);
        $h = $this->bearer($this->tokenFor($owner));
        $base = "/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}";

        $this->getJson($base, $h)->assertOk()->assertJsonPath('payment_route', null);
        $this->postJson("{$base}/payment-terms", ['route' => 'tt'], $this->bearer($this->tokenFor($viewer)))->assertStatus(403);
        $this->postJson("{$base}/payment-terms", ['route' => 'cash'], $h)->assertStatus(422);
        $this->postJson("{$base}/payment-terms", ['route' => 'tt'], $h)->assertOk()
            ->assertJsonPath('payment_route', 'tt')
            ->assertJsonPath('payment_method_summary', '100% TT in advance');

        $ttBytes = $this->bankPdf('Alliance Message Management SWIFTNet pacs.008 UETR d0471c5a Creditor Name: NINGBO CO.');
        $tt = UploadedFile::fake()->createWithContent('swift.pdf', $ttBytes);
        $this->post("{$base}/attachments", ['file' => $tt, 'kind' => 'tt_copy'], $this->bearer($this->tokenFor($viewer)))->assertStatus(403);
        $this->post("{$base}/attachments", ['file' => UploadedFile::fake()->create('a.txt', 1, 'text/plain'), 'kind' => 'tt_copy'], $h)->assertStatus(422);
        $this->post("{$base}/attachments", ['file' => $tt, 'kind' => 'wrong'], $h)->assertStatus(422);
        $res = $this->post("{$base}/attachments", ['file' => $tt, 'kind' => 'tt_copy'], $h)->assertCreated()
            ->assertJsonPath('attachments.0.kind', 'tt_copy')
            ->assertJsonPath('attachments.0.filename', 'swift.pdf');
        $paperId = (int) $res->json('attachments.0.id');

        $this->assertSame($ttBytes, $this->get("{$base}/attachments/{$paperId}", $h)->assertOk()->getContent());
        $this->getJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/attachments/{$paperId}", $this->bearer($this->tokenFor($stranger)))->assertStatus(404);

        // An LC file and the bank's LC copy: the LC file moves to "LC opened", the route reads LC.
        $lc = app(CompanyContext::class)->within($company, fn () => LcFile::query()->create(['company_id' => $company->id, 'purchase_id' => $purchase->id, 'stage' => 'pi_received', 'doc_status' => 'awaiting_docs']));
        $this->post("{$base}/attachments", ['file' => UploadedFile::fake()->createWithContent('lc.pdf', $this->bankPdf('MT700 Form of Documentary Credit IRREVOCABLE Beneficiary: Ningbo Co.')), 'kind' => 'lc_copy', 'label' => 'LC from NCC'], $h)
            ->assertCreated()
            ->assertJsonPath('payment_route', 'lc')
            ->assertJsonCount(2, 'attachments');
        $this->assertSame('lc_opened', $lc->fresh()->stage);

        // The web download follows the same storage.
        $this->actingAs($owner)->withSession(['current_company_id' => $company->id])
            ->get(route('purchases.papers', ['purchase' => $purchase->id, 'attachment' => $paperId]))
            ->assertOk();
    }

    public function test_an_email_attachment_is_saved_onto_an_import_only_by_people_who_may_open_its_mailbox(): void
    {
        $company = $this->company('Noor');
        $owner = $this->staffOf($company, 'super_admin');
        $inventory = $this->staffOf($company, 'inventory_staff'); // no crm.view, no purchasing.update
        $purchase = $this->purchase($company, Purchase::STATUS_FACTORY_PICKUP);
        [$pdf, $zip] = app(CompanyContext::class)->within($company, function () use ($company): array {
            $mailbox = EmailMailbox::query()->create(['company_id' => $company->id, 'name' => 'Sales', 'address' => 'sales-'.$company->id.'@noor.test', 'is_active' => true]);
            $thread = EmailThread::query()->create(['company_id' => $company->id, 'mailbox_id' => $mailbox->id, 'subject' => 'Docs', 'folder' => EmailThread::FOLDER_INBOX, 'status' => EmailThread::STATUS_OPEN]);
            $message = EmailMessage::query()->create(['company_id' => $company->id, 'mailbox_id' => $mailbox->id, 'thread_id' => $thread->id, 'kind' => EmailMessage::KIND_MESSAGE, 'direction' => EmailMessage::IN, 'from_address' => 'factory@x.test', 'subject' => 'Docs']);
            $storage = app(CompanyStorageService::class);
            $pdf = EmailAttachment::query()->create(['company_id' => $company->id, 'message_id' => $message->id, 'filename' => 'invoice.pdf', 'mime' => 'application/pdf', 'size' => 7, 'path' => $storage->putPrivate($company, 'email-attachments', 'f1.bin', 'PDFDATA'), 'is_inline' => false]);
            $zip = EmailAttachment::query()->create(['company_id' => $company->id, 'message_id' => $message->id, 'filename' => 'all.zip', 'mime' => 'application/zip', 'size' => 3, 'path' => $storage->putPrivate($company, 'email-attachments', 'f2.bin', 'ZIP'), 'is_inline' => false]);

            return [$pdf, $zip];
        });
        $url = "/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/attachments/from-email";

        $this->postJson($url, ['email_attachment_id' => $pdf->id], $this->bearer($this->tokenFor($inventory)))->assertStatus(403);
        $this->postJson($url, ['email_attachment_id' => $zip->id], $this->bearer($this->tokenFor($owner)))->assertStatus(422);
        $this->postJson($url, ['email_attachment_id' => $pdf->id], $this->bearer($this->tokenFor($owner)))->assertCreated()
            ->assertJsonPath('attachments.0.kind', 'factory_documents')
            ->assertJsonPath('attachments.0.from_email', true)
            ->assertJsonPath('attachments.0.filename', 'invoice.pdf');

        $paper = PurchaseAttachment::withoutGlobalScopes()->where('purchase_id', $purchase->id)->firstOrFail();
        $this->assertSame('PDFDATA', app(CompanyStorageService::class)->readPrivate($paper->path, $company));
    }

    // ------------------------------------------------------------------ Fixtures

    /** A small PDF with real text on it, like the bank's papers. */
    private function bankPdf(string $text): string
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>'.e($text).'</p>')->output();
    }

    /** @return array{0: Supplier, 1: Product, 2: Warehouse} */
    private function basics(Company $company): array
    {
        return app(CompanyContext::class)->within($company, function () use ($company): array {
            $warehouse = Warehouse::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'MAIN'], ['name' => 'Main', 'is_active' => true, 'is_default' => true]);
            $supplier = Supplier::query()->create(['company_id' => $company->id, 'name' => 'Ningbo Co.', 'is_active' => true]);
            $product = Product::query()->create([
                'company_id' => $company->id, 'name' => 'Knitting Machine', 'sku' => 'KM-'.$company->id, 'cost_price' => 100, 'price' => 200,
                'sale_price' => 200, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 0, 'vat_rate' => 0, 'status' => Product::STATUS_AVAILABLE, 'is_active' => true,
            ]);

            return [$supplier, $product, $warehouse];
        });
    }

    private function purchase(Company $company, string $status): Purchase
    {
        [$supplier, $product, $warehouse] = $this->basics($company);

        return app(CompanyContext::class)->within($company, function () use ($company, $status, $supplier, $product, $warehouse): Purchase {
            $purchase = Purchase::query()->create([
                'company_id' => $company->id, 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id,
                'purchase_date' => '2026-12-01', 'status' => $status,
            ]);
            PurchaseItem::query()->create(['company_id' => $company->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id, 'quantity' => 3, 'unit_cost' => 100, 'subtotal' => 300]);

            return $purchase->fresh();
        });
    }

    private function company(string $name, bool $tradePortal = false): Company
    {
        static $seq = 1;

        return Company::query()->create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid(),
            'invoice_prefix' => 'J'.($seq++),
            'currency' => 'BDT',
            'is_active' => true,
            'trade_portal_enabled' => $tradePortal,
        ]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->attach($company->id, ['role' => $role, 'is_default' => true]);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
