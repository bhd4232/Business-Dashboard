<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Container;
use App\Models\Investor;
use App\Models\InvestorPortalAccount;
use App\Models\LcFile;
use App\Models\MachineSerial;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\InvestorPortalAccountService;
use App\Services\LandedCostService;
use App\Services\LcFileService;
use App\Services\TradeGoodsInService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase M3 of the app's Manager portal (docs/mobile-app/MANAGER-PORTAL-PLAN.md §3
 * Imports, LC files, Landed cost, Serial numbers): the web Trade pages' list, forms
 * and actions through /api/v1/app/office/trade/*, with the web's "trade.*"
 * permissions (never "purchasing.*"), the same services as the web and the CEO
 * Warehouse, and every step through PurchaseWorkflowService.
 */
class MobileAppManagerImportsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private const ALL_TRADE = [
        'trade.access', 'trade.profile.manage', 'trade.sales', 'trade.purchases', 'trade.stock', 'trade.dues',
        'trade.import', 'trade.cashbook', 'trade.lc', 'trade.reports', 'trade.landed_cost', 'trade.money_accounts',
    ];

    private static int $prefix = 7500;

    private Company $company;

    private User $manager;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);

        $this->company = $this->company('Tasneem Machinery', tradePortal: true, attributes: [
            'bank_accounts' => [['bank_name' => 'NCC Bank', 'branch' => 'Gulshan', 'account_name' => 'Tasneem Machinery', 'account_number' => '0123456789']],
        ]);
        $this->manager = $this->tradeUser([$this->company]);
        $this->headers = $this->bearer($this->tokenFor($this->manager));
    }

    // ---- Permissions and companies --------------------------------------

    public function test_each_page_needs_its_trade_permission_and_a_trade_company(): void
    {
        $id = $this->company->id;
        [$purchase, $file] = $this->in($this->company, function (): array {
            $purchase = $this->purchase([['Knitting machine', 2, 100]]);

            return [$purchase, LcFile::query()->create(['purchase_id' => $purchase->id, 'stage' => 'pi_received', 'doc_status' => 'awaiting_docs'])];
        });

        // The manager has no "purchasing.*" at all, yet works the whole journey (trade.* only).
        $this->assertFalse($this->manager->hasPermission('purchasing.view'));
        $this->assertFalse($this->manager->hasPermission('purchasing.update'));
        $this->getJson('/api/v1/app/office/trade/imports', $this->headers)->assertOk();
        $this->getJson("/api/v1/app/office/trade/imports/{$id}/{$purchase->id}", $this->headers)->assertOk()->assertJsonPath('can_update', true);

        // ... while the CEO Warehouse endpoints stay closed to a manager.
        $this->getJson('/api/v1/app/office/warehouse/imports', $this->headers)->assertStatus(403)->assertJsonPath('error', 'manager_portal_only');
        $this->getJson("/api/v1/app/office/warehouse/lc-files/{$id}/{$file->id}", $this->headers)->assertStatus(403);

        // Trade Home only: every M3 endpoint says no.
        $clerk = $this->tradeUser([$this->company], ['trade.access'], 'trade_home_only_m3');
        $clerkHeaders = $this->bearer($this->tokenFor($clerk));

        foreach ([
            '/api/v1/app/office/trade/imports',
            '/api/v1/app/office/trade/imports/new',
            "/api/v1/app/office/trade/imports/{$id}/{$purchase->id}",
            "/api/v1/app/office/trade/imports/{$id}/{$purchase->id}/documents/pi",
            '/api/v1/app/office/trade/lc-files',
            '/api/v1/app/office/trade/lc-files/new',
            "/api/v1/app/office/trade/lc-files/{$id}/{$file->id}",
            "/api/v1/app/office/trade/lc-files/{$id}/{$file->id}/papers/drl",
            "/api/v1/app/office/trade/lc-files/{$id}/{$file->id}/landed-cost",
            '/api/v1/app/office/trade/serials',
        ] as $url) {
            $this->getJson($url, $clerkHeaders)->assertStatus(403)->assertJsonPath('error', 'no_permission');
        }

        foreach ([
            "/api/v1/app/office/trade/imports/{$id}" => ['supplier_id' => 1],
            "/api/v1/app/office/trade/imports/{$id}/{$purchase->id}/advance" => ['status' => 'china_purchased'],
            "/api/v1/app/office/trade/imports/{$id}/{$purchase->id}/arrived" => [],
            "/api/v1/app/office/trade/lc-files/{$id}/{$file->id}/next-stage" => [],
            "/api/v1/app/office/trade/lc-files/{$id}/{$file->id}/landed-cost/rate" => ['exchange_rate' => 120],
        ] as $url => $body) {
            $this->postJson($url, $body, $clerkHeaders)->assertStatus(403);
        }
        $this->assertSame('draft', $purchase->fresh()->status);
        $this->assertSame('pi_received', $file->fresh()->stage);

        // Each permission opens only its own page, as on the web.
        $buyer = $this->tradeUser([$this->company], ['trade.access', 'trade.purchases'], 'trade_buyer_m3');
        $buyerHeaders = $this->bearer($this->tokenFor($buyer));
        $this->getJson('/api/v1/app/office/trade/imports', $buyerHeaders)->assertOk();
        $this->getJson('/api/v1/app/office/trade/lc-files', $buyerHeaders)->assertStatus(403);
        $this->getJson("/api/v1/app/office/trade/lc-files/{$id}/{$file->id}/landed-cost", $buyerHeaders)->assertStatus(403);
        $this->getJson('/api/v1/app/office/trade/serials', $buyerHeaders)->assertStatus(403);
        // Without trade.lc the journey shows no LC file and offers none.
        $this->getJson("/api/v1/app/office/trade/imports/{$id}/{$purchase->id}", $buyerHeaders)->assertOk()->assertJsonPath('lc_file', null)->assertJsonPath('can_create_lc', false);

        // Serial numbers open with LC files or with sales (MachineSerialResource::canAccess()).
        $seller = $this->tradeUser([$this->company], ['trade.access', 'trade.sales'], 'trade_seller_m3');
        $this->getJson('/api/v1/app/office/trade/serials', $this->bearer($this->tokenFor($seller)))->assertOk();
        $lcOnly = $this->tradeUser([$this->company], ['trade.access', 'trade.lc'], 'trade_lc_m3');
        $lcHeaders = $this->bearer($this->tokenFor($lcOnly));
        $this->getJson('/api/v1/app/office/trade/serials', $lcHeaders)->assertOk();
        $this->getJson("/api/v1/app/office/trade/lc-files/{$id}/{$file->id}", $lcHeaders)->assertOk()->assertJsonPath('can_landed_cost', false);

        // A company outside the person's Trade Portal companies, and another company's records.
        $outside = $this->company('Outside', tradePortal: true);
        [$theirPurchase, $theirFile] = $this->in($outside, function (): array {
            $purchase = $this->purchase([['Other machine', 1, 50]]);

            return [$purchase, LcFile::query()->create(['purchase_id' => $purchase->id, 'stage' => 'pi_received', 'doc_status' => 'awaiting_docs'])];
        });
        $this->getJson("/api/v1/app/office/trade/imports?company={$outside->id}", $this->headers)->assertStatus(404)->assertJsonPath('error', 'not_found');
        $this->getJson("/api/v1/app/office/trade/imports/{$outside->id}/{$theirPurchase->id}", $this->headers)->assertStatus(404);
        $this->getJson("/api/v1/app/office/trade/imports/{$id}/{$theirPurchase->id}", $this->headers)->assertStatus(404);
        $this->postJson("/api/v1/app/office/trade/imports/{$id}/{$theirPurchase->id}/arrived", [], $this->headers)->assertStatus(404);
        $this->getJson("/api/v1/app/office/trade/lc-files/{$id}/{$theirFile->id}", $this->headers)->assertStatus(404);
        $this->postJson("/api/v1/app/office/trade/lc-files/{$id}/{$theirFile->id}/next-stage", [], $this->headers)->assertStatus(404);
        $this->assertSame('draft', $theirPurchase->fresh()->status);
        $this->assertSame('pi_received', $theirFile->fresh()->stage);

        // Ordinary staff without trade.access, and an investor token.
        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true, 'password' => self::PASSWORD]);
        $staff->companies()->sync([$this->company->id => ['role' => 'sales_staff', 'is_default' => true]]);
        $this->getJson('/api/v1/app/office/trade/imports', $this->bearer($this->tokenFor($staff->fresh())))->assertStatus(403);

        $investor = $this->investorAccount($this->company('Beta', attributes: ['investor_portal_enabled' => true, 'investor_portal_domain' => 'investor-m3.test']));
        $this->getJson('/api/v1/app/office/trade/lc-files', $this->bearer($this->tokenFor($investor)))->assertStatus(403)->assertJsonPath('error', 'wrong_side');
    }

    // ---- Goods in -----------------------------------------------------------

    public function test_goods_in_saves_like_the_web_and_goods_arrived_walks_the_journey(): void
    {
        $id = $this->company->id;
        [$machine, $cam] = $this->in($this->company, fn (): array => [$this->product('Knitting machine'), $this->product('CAM')]);

        $form = $this->getJson('/api/v1/app/office/trade/imports/new', $this->headers)->assertOk()
            ->assertJsonPath('company_id', $id)
            ->assertJsonPath('purchase_date', now()->toDateString());
        $this->assertContains($machine->id, collect($form->json('products'))->pluck('id')->all());

        // "+ supplier" in the form: the name only, as the web.
        $this->postJson("/api/v1/app/office/trade/imports/{$id}/suppliers", ['name' => ''], $this->headers)->assertStatus(422);
        $supplierId = (int) $this->postJson("/api/v1/app/office/trade/imports/{$id}/suppliers", ['name' => 'Hengli'], $this->headers)
            ->assertCreated()->json('supplier.id');
        $this->assertSame($id, Supplier::withoutGlobalScopes()->findOrFail($supplierId)->company_id);

        // The web form's checks: a date after today, no item, another company's supplier.
        $outsideSupplier = $this->in($this->company('Other', tradePortal: true), fn (): Supplier => Supplier::query()->create(['name' => 'Stranger']));
        $items = [['product_id' => $machine->id, 'quantity' => 2, 'unit_cost' => 1500], ['product_id' => $cam->id, 'quantity' => 10, 'unit_cost' => 20]];
        $this->postJson("/api/v1/app/office/trade/imports/{$id}", ['supplier_id' => $supplierId, 'purchase_date' => now()->addDay()->toDateString(), 'items' => $items], $this->headers)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->postJson("/api/v1/app/office/trade/imports/{$id}", ['supplier_id' => $supplierId, 'purchase_date' => now()->toDateString(), 'items' => []], $this->headers)->assertStatus(422);
        $this->postJson("/api/v1/app/office/trade/imports/{$id}", ['supplier_id' => $outsideSupplier->id, 'purchase_date' => now()->toDateString(), 'items' => $items], $this->headers)->assertStatus(422);

        // Waiting: a draft with its items, nothing in stock yet.
        $waiting = $this->postJson("/api/v1/app/office/trade/imports/{$id}", [
            'supplier_id' => $supplierId, 'purchase_date' => now()->toDateString(), 'lc_number' => 'LC-77', 'note' => 'From Ningbo', 'arrived' => false, 'items' => $items,
        ], $this->headers)->assertCreated()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('lc_number', 'LC-77')
            ->assertJsonPath('goods', 'Knitting machine × 2, CAM × 10')
            ->assertJsonPath('can_arrive', true);
        $waitingId = (int) $waiting->json('id');
        $this->assertSame('These go into stock: Knitting machine × 2, CAM × 10', $waiting->json('arrive_text'));
        $this->assertSame(0, (int) $machine->fresh()->stock);

        $this->getJson('/api/v1/app/office/trade/imports?filter=waiting', $this->headers)->assertOk()
            ->assertJsonPath('rows.0.id', $waitingId)
            ->assertJsonPath('counts.waiting', 1);

        // "Goods arrived": every step through the workflow, then the stock — never the status by hand.
        $this->postJson("/api/v1/app/office/trade/imports/{$id}/{$waitingId}/arrived", [], $this->headers)->assertOk()
            ->assertJsonPath('status', 'received')
            ->assertJsonPath('can_arrive', false)
            ->assertJsonPath('message', 'Goods added to stock');
        $received = Purchase::withoutGlobalScopes()->findOrFail($waitingId);
        $this->assertSame(count(Purchase::FLOW), $received->statusTransitions()->count());
        $this->assertSame(2, (int) $machine->fresh()->stock);
        $this->assertSame(10, (int) $cam->fresh()->stock);
        $this->postJson("/api/v1/app/office/trade/imports/{$id}/{$waitingId}/arrived", [], $this->headers)->assertStatus(422);

        // "Already in the shop": the same stock as the web page's save of the same form.
        $app = $this->postJson("/api/v1/app/office/trade/imports/{$id}", [
            'supplier_id' => $supplierId, 'purchase_date' => now()->toDateString(), 'arrived' => true, 'items' => [['product_id' => $cam->id, 'quantity' => 5, 'unit_cost' => 20]],
        ], $this->headers)->assertCreated()->assertJsonPath('status', 'received');
        $this->assertSame(15, (int) $cam->fresh()->stock);
        $web = $this->in($this->company, fn (): Purchase => app(TradeGoodsInService::class)->create([
            'supplier_id' => $supplierId, 'purchase_date' => now()->toDateString(), 'arrived' => true, 'items' => [['product_id' => $cam->id, 'quantity' => 5, 'unit_cost' => 20]],
        ]));
        $this->assertSame(20, (int) $cam->fresh()->stock);
        $this->assertSame((string) $web->total_amount, (string) Purchase::withoutGlobalScopes()->findOrFail($app->json('id'))->total_amount);

        $this->getJson('/api/v1/app/office/trade/imports?filter=arrived', $this->headers)->assertOk()->assertJsonPath('counts.arrived', 3);
        $this->getJson('/api/v1/app/office/trade/imports?q=LC-77', $this->headers)->assertOk()->assertJsonCount(1, 'rows');
    }

    public function test_the_journey_moves_its_trackers_and_keeps_its_papers(): void
    {
        $id = $this->company->id;
        [$purchase, $file, $shipment, $container] = $this->in($this->company, function (): array {
            $purchase = $this->purchase([['Knitting machine', 2, 100]], ['delivery_terms' => 'CFR', 'port_of_loading' => 'Ningbo', 'port_of_discharge' => 'Chattogram']);
            $file = LcFile::query()->create(['purchase_id' => $purchase->id, 'stage' => 'lc_opened', 'doc_status' => 'awaiting_docs']);
            $container = Container::query()->create(['container_number' => 'MSKU1', 'status' => 'booked']);
            $shipment = Shipment::query()->create(['purchase_id' => $purchase->id, 'container_id' => $container->id, 'tracking_number' => 'T-1', 'status' => 'booked', 'transport_mode' => 'sea']);

            return [$purchase, $file, $shipment, $container];
        });
        $base = "/api/v1/app/office/trade/imports/{$id}/{$purchase->id}";

        $this->getJson($base, $this->headers)->assertOk()
            ->assertJsonPath('next_status.key', 'china_purchased')
            ->assertJsonPath('lc_file.id', $file->id)
            ->assertJsonPath('total_steps', 8)
            ->assertJsonPath('flow.0.papers', ['pi', 'payment', 'bank_letter', 'lc_copy', 'tt_copy']);

        // A wrong step is refused with the workflow's reason.
        $this->postJson("{$base}/advance", ['status' => 'received'], $this->headers)->assertStatus(422)->assertJsonPath('error', 'refused');

        // Sea or air, LC or TT, while still in China.
        $this->postJson("{$base}/transport-mode", ['transport_mode' => 'air'], $this->headers)->assertOk()->assertJsonPath('transport_mode', 'air');
        $this->postJson("{$base}/transport-mode", ['transport_mode' => 'sea'], $this->headers)->assertOk();
        $this->postJson("{$base}/payment-terms", ['route' => 'lc'], $this->headers)->assertOk()->assertJsonPath('payment_method_summary', '100% LC at Sight');

        foreach (['china_purchased', 'factory_pickup'] as $step) {
            $this->postJson("{$base}/advance", ['status' => $step, 'note' => 'ok'], $this->headers)->assertOk()->assertJsonPath('status', $step);
        }
        // Owner 2026-12-13: the goods leave the factory only after the bank's LC or TT copy is saved.
        $this->postJson("{$base}/advance", ['status' => 'china_port_shipped'], $this->headers)->assertStatus(422);
        $this->postJson("{$base}/advance", ['status' => 'china_port_shipped', 'without_bank_copy' => false], $this->headers)->assertStatus(422);
        $this->post("{$base}/attachments", ['file' => UploadedFile::fake()->createWithContent('lc.pdf', $this->bankPdf('MT700 Documentary Credit Beneficiary: HENGLI')), 'kind' => 'lc_copy'], $this->headers)->assertCreated();
        $this->postJson("{$base}/advance", ['status' => 'china_port_shipped', 'note' => 'ok'], $this->headers)->assertOk()->assertJsonPath('status', 'china_port_shipped');
        // Owner 2026-12-26: the day of a step already done can be corrected.
        $day = now()->subDays(5)->toDateString();
        $this->postJson("{$base}/step-date", ['status' => 'factory_pickup', 'date' => $day, 'note' => 'ok'], $this->headers)->assertOk()
            ->assertJsonPath('status', 'china_port_shipped')->assertJsonPath('flow.1.date', $day);
        // One tap moved the LC stage, the shipment and the container (ImportTrackerSync).
        $this->assertSame('on_vessel', $file->fresh()->stage);
        $this->assertSame('in_transit', $shipment->fresh()->status);
        $this->assertSame('in_transit', $container->fresh()->status);

        // Shipment details reach the purchase, the shipment and the LC file.
        $this->postJson("{$base}/logistics", ['vessel_name' => 'MAERSK KOLKATA', 'carrier' => 'Maersk', 'eta' => now()->addDays(9)->toDateString()], $this->headers)->assertOk()
            ->assertJsonPath('message', 'Shipment details updated.');
        $this->assertSame('MAERSK KOLKATA', $file->fresh()->vessel_name);

        // The journey papers: upload, then download the same bytes.
        $this->post("{$base}/attachments", ['file' => UploadedFile::fake()->create('a.txt', 1, 'text/plain'), 'kind' => 'factory_documents'], $this->headers)->assertStatus(422);
        $paperId = (int) $this->post("{$base}/attachments", ['file' => UploadedFile::fake()->createWithContent('docs.pdf', '%PDF-1.4 factory'), 'kind' => 'factory_documents', 'label' => 'Packing'], $this->headers)
            ->assertCreated()->assertJsonPath('attachments.0.kind', 'factory_documents')->json('attachments.0.id');
        $this->assertSame('%PDF-1.4 factory', $this->get("{$base}/attachments/{$paperId}", $this->headers)->assertOk()->getContent());

        // The ERP's PI as a PDF.
        $this->get("{$base}/documents/pi", $this->headers)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // "Goods arrived" from here walks the rest: LC cleared, shipment received, container released, stock in.
        $this->postJson("{$base}/arrived", [], $this->headers)->assertOk()->assertJsonPath('status', 'received');
        $this->assertSame('cleared', $file->fresh()->stage);
        $this->assertSame('received', $shipment->fresh()->status);
        $this->assertSame('released', $container->fresh()->status);
        $this->assertSame(2, (int) Product::withoutGlobalScopes()->where('name', 'Knitting machine')->value('stock'));
    }

    // ---- LC files -------------------------------------------------------------

    public function test_the_manager_portal_saves_pi_details_and_makes_the_word_pi_and_the_bank_letter(): void
    {
        $id = $this->company->id;
        $purchase = $this->in($this->company, fn (): Purchase => $this->purchase([['Knitting machine', 2, 100]]));
        $base = "/api/v1/app/office/trade/imports/{$id}/{$purchase->id}";
        $item = $purchase->items()->first();

        $this->postJson("{$base}/pi-details", [
            'pi_number' => 'HL-2026-07', 'pi_date' => '2026-12-12', 'freight_usd' => 100,
            'items' => [['id' => $item->id, 'fob_unit_price_usd' => 450, 'hs_code' => '84471200']],
        ], $this->headers)->assertOk()
            ->assertJsonPath('message', __('PI details saved.'))
            ->assertJsonPath('pi_number', 'HL-2026-07')
            ->assertJsonPath('bank_letter.ready', true)
            ->assertJsonPath('bank_letter.amount_usd', '1000.00')
            ->assertJsonCount(2, 'bank_letter.banks')
            ->assertJsonStructure(['paper_kinds', 'email_drafts' => ['pi', 'bank_letter_lc', 'bank_letter_tt']]);

        $docx = $this->get("{$base}/documents/pi?format=docx", $this->headers)->assertOk();
        $this->assertStringContainsString('wordprocessingml', (string) $docx->headers->get('Content-Type'));

        $letter = ['route' => 'lc', 'bank' => 'ncc', 'bank_address' => "Gulshan Br.\nDhaka.", 'margin_percent' => 20, 'account_number' => '0123456789', 'remember' => true];
        $pdf = $this->post("{$base}/bank-letter", $letter, $this->headers)->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->post("{$base}/bank-letter", [...$letter, 'format' => 'docx'], $this->headers)->assertOk();
        $this->postJson("{$base}/bank-letter", [...$letter, 'bank' => 'custom'], $this->headers)->assertStatus(422);
        $this->assertSame('NCC Bank Ltd', $purchase->fresh()->bank_letter['bank_name']);
    }

    public function test_lc_file_form_view_papers_scans_and_serials_follow_the_web(): void
    {
        $id = $this->company->id;
        $purchase = $this->in($this->company, fn (): Purchase => $this->purchase([['Knitting machine', 2, 100]]));

        $form = $this->getJson('/api/v1/app/office/trade/lc-files/new', $this->headers)->assertOk()
            ->assertJsonPath('purchases.0.id', $purchase->id)
            ->assertJsonPath('bank_accounts.0.account_number', '0123456789')
            ->assertJsonPath('form.stage', 'pi_received');
        $this->assertStringContainsString($purchase->purchase_number, $form->json('purchases.0.label'));

        $body = [
            'purchase_id' => $purchase->id, 'pi_number' => 'PI-9', 'pi_date' => now()->subDays(20)->toDateString(), 'lc_value_usd' => 2000,
            'delivery_terms' => 'CFR CHATTOGRAM BY SEA', 'goods_description' => 'Circular knitting machine', 'goods_used' => true, 'country_of_origin' => 'CHINA',
            'supplier_company_name' => 'Hengli Machinery Co.', 'supplier_address' => 'Quanzhou, Fujian', 'supplier_email' => 'sales@hengli.test',
            'lc_number' => 'LC-001', 'lc_date' => now()->subDays(10)->toDateString(), 'lc_bank' => "NCC Bank\nGulshan", 'margin_percent' => 10,
            'lc_account_name' => 'Tasneem Machinery', 'lc_account_number' => '0123456789', 'container_number' => 'MSKU7', 'seal_number' => 'S-1',
            'net_weight_kg' => 3000, 'gross_weight_kg' => 3200, 'stage' => 'pi_received', 'doc_status' => 'awaiting_docs',
            // Not on the web form: never saved through it.
            'exchange_rate' => 999,
        ];
        $this->postJson("/api/v1/app/office/trade/lc-files/{$id}", [...$body, 'supplier_email' => 'not-an-email'], $this->headers)->assertStatus(422);
        $this->postJson("/api/v1/app/office/trade/lc-files/{$id}", [...$body, 'stage' => 'nowhere'], $this->headers)->assertStatus(422);
        $created = $this->postJson("/api/v1/app/office/trade/lc-files/{$id}", $body, $this->headers)->assertCreated()
            ->assertJsonPath('lc_number', 'LC-001')
            ->assertJsonPath('title', 'LC LC-001')
            ->assertJsonPath('form.goods_used', true)
            ->assertJsonPath('form.supplier_company_name', 'Hengli Machinery Co.')
            ->assertJsonPath('serial_items.0.label', 'Knitting machine × 2');
        $fileId = (int) $created->json('id');
        $file = LcFile::withoutGlobalScopes()->findOrFail($fileId);
        $this->assertNull($file->exchange_rate);
        // Saved to the purchase, the supplier and the file, as the web form (LcFileService).
        $this->assertSame('PI-9', $purchase->fresh()->pi_number);
        $this->assertSame('Quanzhou, Fujian', $purchase->fresh()->supplier->address);
        $expected = $this->in($this->company, fn (): array => app(LcFileService::class)->formData($file->fresh()->load('purchase.supplier')));
        $this->assertSame($expected['lc_account_number'], $created->json('form.lc_account_number'));
        // A purchase has one LC file.
        $this->postJson("/api/v1/app/office/trade/lc-files/{$id}", $body, $this->headers)->assertStatus(422);

        $base = "/api/v1/app/office/trade/lc-files/{$id}/{$fileId}";

        // Edit details, the web's whole form.
        $this->postJson("{$base}/update", [...$body, 'purchase_id' => null, 'vessel_name' => 'MAERSK', 'stage' => 'lc_opened'], $this->headers)->assertOk()
            ->assertJsonPath('stage', 'lc_opened')
            ->assertJsonPath('vessel_name', 'MAERSK')
            ->assertJsonPath('message', 'LC file updated.');

        // Next stage, to the last one and no further.
        $this->postJson("{$base}/next-stage", [], $this->headers)->assertOk()->assertJsonPath('stage', 'under_inspection')->assertJsonPath('message', 'Stage changed');
        $this->in($this->company, fn () => $file->fresh()->update(['stage' => 'cleared']));
        $this->postJson("{$base}/next-stage", [], $this->headers)->assertStatus(422);

        // The papers: a ready one prints, one with blanks says what is missing.
        $this->getJson("{$base}/papers/shipment-advice", $this->headers)->assertStatus(422)->assertJsonPath('error', 'refused');
        $this->get("{$base}/papers/drl", $this->headers)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson("{$base}/papers/nothing", $this->headers)->assertStatus(404);

        // Upload scan, then the same bytes back; the purchase's journey papers open from here too.
        $scanId = (int) $this->post("{$base}/scans", ['file' => UploadedFile::fake()->createWithContent('lc.pdf', '%PDF-1.4 lc'), 'label' => 'LC copy'], $this->headers)
            ->assertCreated()->assertJsonPath('attachments.0.label', 'LC copy')->json('attachments.0.id');
        $this->assertSame('%PDF-1.4 lc', $this->get("{$base}/scans/{$scanId}", $this->headers)->assertOk()->getContent());
        $paperId = (int) $this->post("/api/v1/app/office/trade/imports/{$id}/{$purchase->id}/attachments", ['file' => UploadedFile::fake()->createWithContent('tt.pdf', $ttBytes = $this->bankPdf('SWIFT pacs.008 Creditor: HENGLI')), 'kind' => 'tt_copy'], $this->headers)
            ->assertCreated()->json('attachments.0.id');
        $this->getJson($base, $this->headers)->assertOk()->assertJsonPath('purchase_papers.0.id', $paperId);
        $this->assertSame($ttBytes, $this->get("{$base}/purchase-papers/{$paperId}", $this->headers)->assertOk()->getContent());

        // Serial numbers on the LC file: never more than the purchase's quantity, never twice.
        $machineId = (int) $created->json('serial_items.0.product_id');
        $this->postJson("{$base}/serials", ['product_id' => $machineId, 'serials' => "SN-1\nSN-2\nSN-3"], $this->headers)->assertStatus(422);
        $this->postJson("{$base}/serials", ['product_id' => $machineId, 'serials' => "SN-1\nSN-2"], $this->headers)->assertOk()
            ->assertJsonPath('added', 2)
            ->assertJsonPath('message', '2 serial numbers saved')
            ->assertJsonCount(2, 'serials');
        $this->assertSame(2, MachineSerial::withoutGlobalScopes()->where('purchase_id', $purchase->id)->count());

        // The Serial numbers page: search, in the shop / sold.
        $this->getJson('/api/v1/app/office/trade/serials?q=SN-2', $this->headers)->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.where', 'In the shop')
            ->assertJsonPath('rows.0.lc_number', 'LC-001');
        $this->getJson('/api/v1/app/office/trade/serials?sold=yes', $this->headers)->assertOk()->assertJsonCount(0, 'rows');

        $this->getJson('/api/v1/app/office/trade/lc-files?stage=cleared', $this->headers)->assertOk()
            ->assertJsonPath('rows.0.id', $fileId)
            ->assertJsonPath('counts.cleared', 1);
        $this->getJson('/api/v1/app/office/trade/lc-files?q=LC-001', $this->headers)->assertOk()->assertJsonCount(1, 'rows');
    }

    // ---- Landed cost ------------------------------------------------------------

    public function test_landed_cost_lines_bank_rate_and_apply_equal_the_web_worksheet(): void
    {
        $id = $this->company->id;
        [$file, $machine] = $this->in($this->company, function (): array {
            $purchase = $this->purchase([['Knitting machine', 2, 100000]]);

            return [LcFile::query()->create(['purchase_id' => $purchase->id, 'stage' => 'lc_opened', 'doc_status' => 'awaiting_docs', 'lc_value_usd' => 1000]), Product::query()->where('name', 'Knitting machine')->firstOrFail()];
        });
        $base = "/api/v1/app/office/trade/lc-files/{$id}/{$file->id}/landed-cost";

        $this->getJson($base, $this->headers)->assertOk()->assertJsonPath('goods_from', 'lines')->assertJsonPath('goods_bdt', '200000.00');

        // The web window's checks.
        $this->postJson("{$base}/lines", ['kind' => 'duty', 'amount' => 0, 'source' => 'cnf_agent'], $this->headers)->assertStatus(422);
        $this->postJson("{$base}/lines", ['kind' => 'other', 'amount' => 10, 'source' => 'other'], $this->headers)->assertStatus(422);
        $this->postJson("{$base}/lines", ['kind' => 'duty', 'amount' => 5000, 'source' => 'cnf_agent', 'paid_on' => now()->addDay()->toDateString()], $this->headers)->assertStatus(422);
        $this->postJson("{$base}/lines", ['kind' => 'duty', 'amount' => 5000, 'source' => 'cnf_agent', 'paid_on' => now()->toDateString(), 'note' => 'Bill 7'], $this->headers)->assertOk()
            ->assertJsonPath('message', 'Cost added')
            ->assertJsonPath('costs', '5000.00');
        $lineId = (int) $this->postJson("{$base}/lines", ['kind' => 'other', 'label' => 'Tips', 'amount' => 300, 'source' => 'owner'], $this->headers)->assertOk()->json('lines.1.id');

        // The bank rate: the goods become the LC value × the rate.
        $this->postJson("{$base}/rate", ['exchange_rate' => 0], $this->headers)->assertStatus(422);
        $sheet = $this->postJson("{$base}/rate", ['exchange_rate' => 122.5], $this->headers)->assertOk()
            ->assertJsonPath('message', 'Rate saved')
            ->assertJsonPath('rate', '122.5000')
            ->assertJsonPath('goods_from', 'rate')
            ->assertJsonPath('goods_bdt', '122500.00');
        $web = $this->in($this->company, fn (): array => app(LandedCostService::class)->worksheet($file->fresh()));
        $this->assertSame(number_format($web['total'], 2, '.', ''), $sheet->json('total'));
        $this->assertSame(number_format($web['per_unit'], 2, '.', ''), $sheet->json('per_unit'));
        $this->assertStringContainsString('Knitting machine', (string) $sheet->json('apply_text'));

        // Remove a line, then apply to the stock buying price.
        $this->deleteJson("{$base}/lines/{$lineId}", [], $this->headers)->assertOk()->assertJsonPath('message', 'Cost removed')->assertJsonPath('costs', '5000.00');
        $this->postJson("{$base}/apply", [], $this->headers)->assertOk()
            ->assertJsonPath('changed_count', 1)
            ->assertJsonPath('message', 'Buying price updated for 1 items');
        $this->assertSame('63750.00', number_format((float) $machine->fresh()->cost_price, 2, '.', ''));
        $this->assertNotNull($file->fresh()->landed_cost_applied_at);

        // Clearing the rate goes back to the purchase lines.
        $this->postJson("{$base}/rate", ['exchange_rate' => null], $this->headers)->assertOk()->assertJsonPath('rate', null)->assertJsonPath('goods_from', 'lines');
    }

    // ---- Helpers ----------------------------------------------------------------

    /**
     * A draft purchase with its items (name, quantity, buying price).
     *
     * @param  list<array{0: string, 1: int, 2: float|int}>  $lines
     * @param  array<string, mixed>  $attributes
     */
    private function purchase(array $lines, array $attributes = []): Purchase
    {
        $supplier = Supplier::query()->create(['name' => 'Hengli']);
        $purchase = Purchase::query()->create(['supplier_id' => $supplier->id, 'purchase_date' => now()->toDateString(), 'status' => 'draft', ...$attributes]);

        foreach ($lines as [$name, $quantity, $cost]) {
            $product = Product::query()->where('name', $name)->first() ?? $this->product($name);
            $purchase->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $cost]);
        }

        return $purchase->refresh();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    private function product(string $name): Product
    {
        return Product::query()->create(['name' => $name, 'sku' => 'M3-'.uniqid(), 'unit' => 'pcs', 'sale_price' => 0, 'price' => 0, 'is_active' => true]);
    }

    /**
     * @param  list<Company>  $companies
     * @param  list<string>|null  $permissions
     */
    private function tradeUser(array $companies, ?array $permissions = null, string $slug = 'trade_manager_m3'): User
    {
        if (! UserRole::query()->where('slug', $slug)->exists()) {
            UserRole::query()->create(['name' => 'Role '.$slug, 'slug' => $slug, 'permissions' => $permissions ?? self::ALL_TRADE, 'is_active' => true]);
        }

        $user = User::factory()->create(['role' => $slug, 'is_active' => true, 'password' => self::PASSWORD]);
        $sync = [];

        foreach ($companies as $i => $company) {
            $sync[$company->getKey()] = ['role' => $slug, 'is_default' => $i === 0];
        }

        $user->companies()->sync($sync);

        return $user->fresh();
    }

    /** @param  array<string, mixed>  $attributes */
    private function company(string $name, bool $tradePortal = false, array $attributes = []): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'MI'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'trade_portal_enabled' => $tradePortal,
            ...$attributes,
        ]);
    }

    private function investorAccount(Company $company): InvestorPortalAccount
    {
        $investor = Investor::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'name' => 'Rahim', 'phone' => '01711000777']);
        $account = app(InvestorPortalAccountService::class)->ensureAccount($investor);
        $account->forceFill(['status' => InvestorPortalAccount::STATUS_ACTIVE, 'password' => self::PASSWORD])->save();

        return $account;
    }

    private function tokenFor(User|InvestorPortalAccount $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    /** A small PDF with real text on it, like the bank's papers. */
    private function bankPdf(string $text): string
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>'.e($text).'</p>')->output();
    }
}
