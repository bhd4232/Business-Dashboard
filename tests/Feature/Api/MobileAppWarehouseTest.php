<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Company;
use App\Models\Container;
use App\Models\LandedCostLine;
use App\Models\LcFile;
use App\Models\LcFileAttachment;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileAppWarehouseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_warehouse_home_and_imports_flow_work_with_documents_and_guards(): void
    {
        $company = $this->company('Tasneem', tradePortal: true);
        $other = $this->company('Other Co', tradePortal: true);
        $owner = $this->staffOf($company, 'super_admin');
        $sales = $this->staffOf($company, 'sales_staff'); // has inventory.view, NO purchasing.view / trade.lc
        $managerOther = $this->staffOf($other, 'manager'); // cannot see $company

        [$purchase, $lc] = $this->seedImportGraph($company);

        // W1 Home for owner sees in-transit, at-port, open LC, stock & active imports
        $this->getJson('/api/v1/app/office/warehouse/home', $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('in_transit_count', 1)
            ->assertJsonPath('at_port_count', 1)
            ->assertJsonPath('open_lc_count', 1)
            ->assertJsonPath('active_shipments_count', 1)
            // CEO-031: the low ones split into nothing left and still on the shelf.
            ->assertJsonPath('low_stock_count', 1)
            ->assertJsonPath('out_of_stock_count', 1)
            ->assertJsonPath('running_low_count', 0)
            ->assertJsonPath('can_imports', true)
            ->assertJsonPath('can_lc', true)
            ->assertJsonPath('can_landed_cost', true)
            ->assertJsonCount(1, 'active_imports');

        // W2 Imports list
        $this->getJson('/api/v1/app/office/warehouse/imports?filter=in_transit', $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('in_transit_count', 1)
            ->assertJsonPath('at_port_count', 1)
            ->assertJsonPath('items.0.id', $purchase->id)
            ->assertJsonPath('items.0.step_index', 4)
            ->assertJsonPath('items.0.progress_percent', 50);

        // Sales staff lacks purchasing.view -> 403
        $this->getJson('/api/v1/app/office/warehouse/imports', $this->bearer($this->tokenFor($sales)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        // W2 Import detail
        $this->getJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}", $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('status', Purchase::STATUS_CHITTAGONG_ARRIVED)
            ->assertJsonPath('step_index', 4)
            ->assertJsonPath('next_status.key', Purchase::STATUS_CHITTAGONG_UNLOADED)
            ->assertJsonPath('lc_file.id', $lc->id)
            ->assertJsonCount(8, 'flow')
            ->assertJsonCount(3, 'documents');

        // Cross-company isolation -> 404
        $this->getJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}", $this->bearer($this->tokenFor($managerOther)))
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');

        // W2 Advance invalid jump (skipping step 5 straight to received) -> 422 refused
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/advance", [
            'status' => Purchase::STATUS_RECEIVED,
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        // W2 Advance valid next step (4 -> 5)
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/advance", [
            'status' => Purchase::STATUS_CHITTAGONG_UNLOADED,
            'note' => 'Cleared customs at Ctg',
        ], $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('status', Purchase::STATUS_CHITTAGONG_UNLOADED)
            ->assertJsonPath('step_index', 5)
            ->assertJsonPath('history.0.note', 'Cleared customs at Ctg');

        // W2 PI PDF succeeds and fills pi_number
        $piRes = $this->get("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/documents/pi", $this->bearer($this->tokenFor($owner)));
        $piRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $piRes->headers->get('Content-Type'));
        $this->assertNotEmpty($purchase->fresh()->pi_number);

        // W2 CI PDF refused when shipping details blank, succeeds when filled
        $purchase->update(['port_of_loading' => null]);
        $this->getJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/documents/ci", $this->bearer($this->tokenFor($owner)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        $purchase->update(['port_of_loading' => 'NINGBO, CHINA']);
        $ciRes = $this->get("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/documents/ci", $this->bearer($this->tokenFor($owner)));
        $ciRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $ciRes->headers->get('Content-Type'));

        // Permission check on advance (inventory_staff has purchasing.view but NOT purchasing.update -> 403)
        $invStaff = $this->staffOf($company, 'inventory_staff');
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/advance", [
            'status' => Purchase::STATUS_IN_TRANSIT_TO_WAREHOUSE,
        ], $this->bearer($this->tokenFor($invStaff)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');
    }

    public function test_late_imports_port_overdue_and_money_in_imports_follow_the_erp_rules(): void
    {
        $company = $this->company('Tasneem', tradePortal: true);
        $owner = $this->staffOf($company, 'super_admin');
        [$atPort] = $this->seedImportGraph($company);

        app(CompanyContext::class)->within($company, function () use ($company, $atPort): void {
            // Landed at the port 10 days ago: past the 4 free days.
            $atPort->statusTransitions()->create(['company_id' => $company->id, 'from_status' => Purchase::STATUS_CHINA_PORT_SHIPPED, 'to_status' => Purchase::STATUS_CHITTAGONG_ARRIVED, 'source' => 'test'])
                ->forceFill(['created_at' => now()->subDays(10)])->save();

            // On the sea, ETA 9 days ago: late.
            $late = $atPort->replicate(['purchase_number', 'lc_number']);
            $late->purchase_number = 'PO-2026-050';
            $late->status = Purchase::STATUS_CHINA_PORT_SHIPPED;
            $late->total_amount = 50000;
            $late->save();
            Shipment::query()->create(['company_id' => $company->id, 'purchase_id' => $late->id, 'tracking_number' => 'TRK-50', 'status' => 'shipped', 'estimated_arrival' => now()->subDays(9)->toDateString()]);

            // On the sea, ETA next week: on time.
            $onTime = $atPort->replicate(['purchase_number', 'lc_number']);
            $onTime->purchase_number = 'PO-2026-051';
            $onTime->status = Purchase::STATUS_CHINA_PORT_SHIPPED;
            $onTime->total_amount = 20000;
            $onTime->save();
            Shipment::query()->create(['company_id' => $company->id, 'purchase_id' => $onTime->id, 'tracking_number' => 'TRK-51', 'status' => 'shipped', 'estimated_arrival' => now()->addDays(7)->toDateString()]);
        });

        $home = $this->getJson('/api/v1/app/office/warehouse/home', $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('late_count', 1)
            ->assertJsonPath('port_overdue_count', 1)
            ->assertJsonPath('port_free_days', 4)
            ->assertJsonPath('money_in_imports.0.currency', 'BDT')
            // Problems first: the one stuck at the port, then the late one.
            ->assertJsonPath('active_imports.0.port_overdue', true)
            ->assertJsonPath('active_imports.0.days_at_port', 10)
            ->assertJsonPath('active_imports.1.late', true)
            ->assertJsonPath('active_imports.1.days_late', 9);
        $open = app(CompanyContext::class)->within($company, fn () => (float) Purchase::query()->whereIn('status', [Purchase::STATUS_CHITTAGONG_ARRIVED, Purchase::STATUS_CHINA_PORT_SHIPPED])->sum('total_amount'));
        $this->assertGreaterThan(0, $open);
        $this->assertEqualsWithDelta($open, (float) $home->json('money_in_imports.0.amount'), 0.01);
        $this->assertFalse(collect($home->json('active_imports'))->firstWhere('purchase_number', 'PO-2026-051')['late']);

        // The CEO home turns red: goods at the port past the free days.
        $company->forceFill(['ims_enabled' => true, 'ims_domain' => 'ims-tasneem.test'])->save();
        $this->getJson('/api/v1/app/office/home', $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('health.areas.imports', 'red')
            ->assertJsonPath('health.alerts.0.key', 'port_overdue');
    }

    public function test_lc_files_papers_and_landed_cost_work_with_guards(): void
    {
        $company = $this->company('Tasneem', tradePortal: true);
        $nonTrade = $this->company('No Trade Co', tradePortal: false);
        $owner = $this->staffOf($company, 'super_admin');
        $manager = $this->staffOf($company, 'manager'); // lacks trade.lc & trade.landed_cost

        [$purchase, $lc, $product] = $this->seedImportGraph($company);

        // Manager lacks trade.lc -> 403
        $this->getJson('/api/v1/app/office/warehouse/lc-files', $this->bearer($this->tokenFor($manager)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        // W3 LC list & detail
        $this->getJson('/api/v1/app/office/warehouse/lc-files', $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('total_count', 1)
            ->assertJsonPath('open_count', 1)
            ->assertJsonPath('items.0.id', $lc->id);

        $this->getJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}", $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('stage', 'on_vessel')
            ->assertJsonPath('next_stage.key', 'port_clearance')
            ->assertJsonCount(5, 'papers')
            ->assertJsonPath('can_landed_cost', true);

        // Non-trade company returns 404
        $this->getJson("/api/v1/app/office/warehouse/lc-files/{$nonTrade->id}/{$lc->id}", $this->bearer($this->tokenFor($owner)))
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');

        // W3 Next stage (on_vessel -> port_clearance -> cleared, then 422)
        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/next-stage", [], $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('stage', 'port_clearance');

        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/next-stage", [], $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('stage', 'cleared')
            ->assertJsonPath('next_stage', null);

        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/next-stage", [], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        // W3 Paper PDF: DRL ready -> PDF, Shipment Advice missing cover_note -> 422 refused
        $drlRes = $this->get("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/papers/drl", $this->bearer($this->tokenFor($owner)));
        $drlRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $drlRes->headers->get('Content-Type'));

        $this->getJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/papers/shipment-advice", $this->bearer($this->tokenFor($owner)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused')
            ->assertJsonStructure(['missing']);

        // W5 Landed Cost: manager lacks trade.landed_cost -> 403
        $this->getJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/landed-cost", $this->bearer($this->tokenFor($manager)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        // W5 Landed Cost show, add line, invalid line 422, delete line, apply to stock
        $this->getJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/landed-cost", $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('quantity', 10)
            ->assertJsonPath('can_apply', true);

        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/landed-cost/lines", [
            'kind' => 'duty',
            'amount' => 0,
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        $added = $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/landed-cost/lines", [
            'kind' => 'duty',
            'source' => 'cnf_agent',
            'amount' => 50000,
            'note' => 'Customs bill #9',
        ], $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('costs', '50000.00')
            ->assertJsonCount(1, 'lines');

        $lineId = (int) $added->json('lines.0.id');
        $this->assertGreaterThan(0, $lineId);

        // Apply to stock updates product cost_price & records applied_at
        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/landed-cost/apply", [], $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('changed_count', 1);

        $this->assertNotNull($lc->fresh()->landed_cost_applied_at);
        $this->assertGreaterThan(1000.0, (float) $product->fresh()->cost_price);

        // Delete cost line
        $this->deleteJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/landed-cost/lines/{$lineId}", [], $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonCount(0, 'lines');
    }

    public function test_shipments_containers_and_suppliers_endpoints(): void
    {
        $company = $this->company('ZamZam', tradePortal: true);
        $other = $this->company('Other Co', tradePortal: false);
        $manager = $this->staffOf($company, 'manager');
        $invStaff = $this->staffOf($company, 'inventory_staff'); // purchasing.view only
        $otherManager = $this->staffOf($other, 'manager');

        [, , , $shipment, $container] = $this->seedImportGraph($company);

        // W4 Shipments & Containers list
        $this->getJson('/api/v1/app/office/warehouse/shipments', $this->bearer($this->tokenFor($manager)))
            ->assertOk()
            ->assertJsonPath('can_update', true)
            ->assertJsonPath('active_shipments_count', 1)
            ->assertJsonPath('active_containers_count', 1)
            ->assertJsonPath('shipments.0.id', $shipment->id)
            ->assertJsonPath('containers.0.id', $container->id);

        // W4 Update shipment & container status
        $this->postJson("/api/v1/app/office/warehouse/shipments/{$company->id}/{$shipment->id}/status", [
            'status' => 'customs',
        ], $this->bearer($this->tokenFor($manager)))
            ->assertOk()
            ->assertJsonPath('shipment.status', 'customs');

        $this->postJson("/api/v1/app/office/warehouse/containers/{$company->id}/{$container->id}/status", [
            'status' => 'arrived',
        ], $this->bearer($this->tokenFor($manager)))
            ->assertOk()
            ->assertJsonPath('container.status', 'arrived');

        // Invalid status -> 422 refused
        $this->postJson("/api/v1/app/office/warehouse/shipments/{$company->id}/{$shipment->id}/status", [
            'status' => 'teleported',
        ], $this->bearer($this->tokenFor($manager)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        // Permission check -> 403 for inventory_staff
        $this->postJson("/api/v1/app/office/warehouse/containers/{$company->id}/{$container->id}/status", [
            'status' => 'released',
        ], $this->bearer($this->tokenFor($invStaff)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        // Cross-company -> 404
        $this->postJson("/api/v1/app/office/warehouse/shipments/{$company->id}/{$shipment->id}/status", [
            'status' => 'received',
        ], $this->bearer($this->tokenFor($otherManager)))
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');

        // W6 Suppliers & Payments read-only
        $this->getJson('/api/v1/app/office/warehouse/suppliers', $this->bearer($this->tokenFor($invStaff)))
            ->assertOk()
            ->assertJsonPath('supplier_count', 1)
            ->assertJsonCount(1, 'suppliers')
            ->assertJsonCount(1, 'payments');
    }

    public function test_company_row_and_company_filter_isolate_companies(): void
    {
        $noor = $this->company('Noor Solar', tradePortal: true);
        $zamzam = $this->company('ZamZam International', tradePortal: false);
        $idle = $this->company('ZamZam Gadget', tradePortal: false);

        $owner = $this->staffOf($noor, 'super_admin');
        $noorManager = $this->staffOf($noor, 'manager'); // cannot open ZamZam

        $this->seedImportGraph($noor);
        $this->seedImportGraph($zamzam);

        $activeCompanyCount = Company::query()->where('is_active', true)->count();

        // Super admin sees all active companies sorted by running work
        $home = $this->getJson('/api/v1/app/office/warehouse/home', $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('in_transit_count', 2)
            ->assertJsonPath('open_lc_count', 1)
            ->assertJsonPath('can_create_purchase', true)
            ->assertJsonPath('can_create_lc', true)
            ->assertJsonCount($activeCompanyCount, 'companies');

        $companies = collect($home->json('companies'))->keyBy('id');
        $this->assertSame(1, $companies[$noor->id]['running_count']);
        $this->assertSame(1, $companies[$noor->id]['open_lc_count']);
        $this->assertSame(1, $companies[$zamzam->id]['running_count']);
        $this->assertSame(0, $companies[$idle->id]['running_count']);

        // Filtering home + imports + shipments + suppliers by Noor narrows strictly to Noor
        $this->getJson("/api/v1/app/office/warehouse/home?company_id={$noor->id}", $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('selected_company_id', $noor->id)
            ->assertJsonPath('in_transit_count', 1)
            ->assertJsonPath('open_lc_count', 1)
            ->assertJsonCount($activeCompanyCount, 'companies');

        $this->getJson("/api/v1/app/office/warehouse/imports?company_id={$zamzam->id}", $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('in_transit_count', 1)
            ->assertJsonPath('items.0.company_id', $zamzam->id);

        $this->getJson("/api/v1/app/office/warehouse/shipments?company_id={$noor->id}", $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('shipments.0.company_id', $noor->id)
            ->assertJsonCount(1, 'shipments');

        $this->getJson("/api/v1/app/office/warehouse/suppliers?company_id={$zamzam->id}", $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('supplier_count', 1)
            ->assertJsonPath('suppliers.0.company_id', $zamzam->id);

        // Manager assigned only to Noor cannot filter by ZamZam -> 404
        $this->getJson("/api/v1/app/office/warehouse/home?company_id={$zamzam->id}", $this->bearer($this->tokenFor($noorManager)))
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');

        $this->getJson("/api/v1/app/office/warehouse/imports?company_id={$zamzam->id}", $this->bearer($this->tokenFor($noorManager)))
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');
    }

    public function test_create_purchase_and_in_transit_step_logistics_work_with_guards(): void
    {
        $company = $this->company('Noor Solar', tradePortal: true);
        $other = $this->company('Other Co', tradePortal: true);
        $owner = $this->staffOf($company, 'super_admin');
        $invStaff = $this->staffOf($company, 'inventory_staff'); // purchasing.view only, NO create/update
        $otherManager = $this->staffOf($other, 'manager');

        [$existingPurchase, $lc, $product] = $this->seedImportGraph($company);
        $supplier = $existingPurchase->supplier;
        $warehouse = $existingPurchase->warehouse;
        [, , $otherProduct] = $this->seedImportGraph($other);

        // 403 without purchasing.create
        $this->getJson('/api/v1/app/office/warehouse/imports/create-options', $this->bearer($this->tokenFor($invStaff)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}", [], $this->bearer($this->tokenFor($invStaff)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        // 404 for another company
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}", [
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-12-10',
            'status' => Purchase::STATUS_CHINA_PURCHASED,
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 1200]],
        ], $this->bearer($this->tokenFor($otherManager)))
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');

        // Create options returns suppliers, warehouses, products & valid new statuses
        $this->getJson("/api/v1/app/office/warehouse/imports/create-options?company_id={$company->id}", $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('company_id', $company->id)
            ->assertJsonCount(1, 'suppliers')
            ->assertJsonCount(1, 'products')
            ->assertJsonCount(2, 'statuses');

        // Missing items -> 422
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}", [
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-12-10',
            'status' => Purchase::STATUS_CHINA_PURCHASED,
            'items' => [],
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        // Product from another company -> 422
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}", [
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-12-10',
            'status' => Purchase::STATUS_CHINA_PURCHASED,
            'items' => [['product_id' => $otherProduct->id, 'quantity' => 2, 'unit_cost' => 500]],
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        // Happy path: creates purchase with items and computes totals via PurchaseWorkflowService
        $created = $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}", [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => '2026-12-10',
            'status' => Purchase::STATUS_CHINA_PURCHASED,
            'port_of_loading' => 'SHENZHEN, CHINA',
            'port_of_discharge' => 'CHATTOGRAM SEAPORT',
            'delivery_terms' => 'CFR CHATTOGRAM',
            'note' => 'Urgent solar batch',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 2500],
            ],
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status', Purchase::STATUS_CHINA_PURCHASED)
            ->assertJsonPath('total_amount', '10000.00')
            ->assertJsonPath('due_amount', '10000.00')
            ->assertJsonCount(1, 'items');

        $newPurchaseId = (int) $created->json('id');

        // Advancing step records who & when directly on the flow step
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$newPurchaseId}/advance", [
            'status' => Purchase::STATUS_FACTORY_PICKUP,
            'note' => 'Picked up by Shenzhen forwarder',
        ], $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('flow.1.key', Purchase::STATUS_FACTORY_PICKUP)
            ->assertJsonPath('flow.1.changed_by', $owner->name)
            ->assertJsonPath('flow.1.note', 'Picked up by Shenzhen forwarder');

        // Step logistics update: 403 without purchasing.update, 404 for another company
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$existingPurchase->id}/logistics", [
            'vessel_name' => 'MV OCEAN STAR',
        ], $this->bearer($this->tokenFor($invStaff)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$existingPurchase->id}/logistics", [
            'vessel_name' => 'MV OCEAN STAR',
        ], $this->bearer($this->tokenFor($otherManager)))
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');

        // Happy path: updates Purchase, Shipment, Container & linked LC file via LcFileService::save()
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$existingPurchase->id}/logistics", [
            'vessel_name' => 'MV OCEAN STAR',
            'bl_number' => 'BL-NEW-777',
            'eta' => '2026-12-22',
            'container_number' => 'CMAU-112233',
            'carrier' => 'CMA CGM',
            'port_of_loading' => 'SHANGHAI, CHINA',
        ], $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('port_of_loading', 'SHANGHAI, CHINA')
            ->assertJsonPath('lc_file.vessel_name', 'MV OCEAN STAR')
            ->assertJsonPath('lc_file.bl_number', 'BL-NEW-777')
            ->assertJsonPath('lc_file.eta', '2026-12-22')
            ->assertJsonPath('lc_file.container_number', 'CMAU-112233')
            ->assertJsonPath('shipments.0.carrier', 'CMA CGM')
            ->assertJsonPath('shipments.0.container_number', 'CMAU-112233');

        $this->assertSame('MV OCEAN STAR', $lc->fresh()->vessel_name);
        $this->assertSame('BL-NEW-777', $lc->fresh()->bl_number);
    }

    public function test_lc_create_update_and_paper_upload_work_with_guards(): void
    {
        Storage::fake('local');

        $company = $this->company('Tasneem Net', tradePortal: true);
        $nonTrade = $this->company('Non Trade Co', tradePortal: false);
        $otherTrade = $this->company('Other Trade', tradePortal: true);
        $owner = $this->staffOf($company, 'super_admin');
        $manager = $this->staffOf($company, 'manager'); // lacks trade.lc
        $otherTradeUser = $this->staffOf($otherTrade, 'super_admin');
        // Non-super-admin with trade.access + trade.lc assigned only to $otherTrade
        $otherStaff = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $otherStaff->companies()->attach($otherTrade->id, ['role' => 'manager', 'is_default' => true]);

        [$existingPurchase, $lc, $product] = $this->seedImportGraph($company);
        // Set rare fields on existing LC to verify mobile update preserves them
        $lc->update([
            'insurer_name' => 'Green Delta Insurance',
            'psi_agency' => 'Intertek',
            'bank_bin' => '000483356-0202',
        ]);

        // Create a second purchase without an LC file yet
        $secondPurchase = app(CompanyContext::class)->within($company, fn (): Purchase => Purchase::query()->create([
            'company_id' => $company->id,
            'warehouse_id' => $existingPurchase->warehouse_id,
            'supplier_id' => $existingPurchase->supplier_id,
            'purchase_number' => 'PO-2026-099',
            'purchase_date' => '2026-12-09',
            'status' => Purchase::STATUS_CHINA_PURCHASED,
        ]));

        // 403 without trade.lc
        $this->getJson('/api/v1/app/office/warehouse/lc-files/create-options', $this->bearer($this->tokenFor($manager)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}", [
            'purchase_id' => $secondPurchase->id,
        ], $this->bearer($this->tokenFor($manager)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        // 404 on non-trade company
        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$nonTrade->id}", [
            'purchase_id' => $secondPurchase->id,
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(404)
            ->assertJsonPath('error', 'not_found');

        // Create options lists only purchases without an LC file
        $this->getJson("/api/v1/app/office/warehouse/lc-files/create-options?company_id={$company->id}", $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonCount(1, 'purchases')
            ->assertJsonPath('purchases.0.id', $secondPurchase->id);

        // Creating duplicate LC for purchase that already has one -> 422 refused
        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}", [
            'purchase_id' => $existingPurchase->id,
            'lc_number' => 'LC-DUP-1',
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        // Happy path: create new LC file via LcFileService::save()
        $createdLc = $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}", [
            'purchase_id' => $secondPurchase->id,
            'lc_number' => 'LC-2026-500',
            'lc_bank' => 'Islami Bank Gulshan',
            'lc_value_usd' => 25000,
            'stage' => 'lc_opened',
            'doc_status' => 'awaiting_docs',
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('lc_number', 'LC-2026-500')
            ->assertJsonPath('lc_bank', 'Islami Bank Gulshan')
            ->assertJsonPath('lc_value_usd', '25000.00')
            ->assertJsonPath('stage', 'lc_opened');

        $this->assertSame('LC-2026-500', $secondPurchase->fresh()->lc_number);

        // LC Update: 403 without trade.lc, happy path saves through LcFileService::save() and preserves rare fields
        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/update", [
            'lc_bank' => 'City Bank Trade Branch',
        ], $this->bearer($this->tokenFor($manager)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        $this->postJson("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/update", [
            'lc_bank' => 'City Bank Trade Branch',
            'lc_number' => 'LC-2026-009-REV',
            'lc_value_usd' => 14500.50,
            'vessel_name' => 'MV PADMA EXPRESS',
            'bl_number' => 'BL-PADMA-88',
            'eta' => '2026-12-25',
            'doc_status' => 'released',
        ], $this->bearer($this->tokenFor($owner)))
            ->assertOk()
            ->assertJsonPath('lc_bank', 'City Bank Trade Branch')
            ->assertJsonPath('lc_number', 'LC-2026-009-REV')
            ->assertJsonPath('lc_value_usd', '14500.50')
            ->assertJsonPath('vessel_name', 'MV PADMA EXPRESS')
            ->assertJsonPath('bl_number', 'BL-PADMA-88')
            ->assertJsonPath('eta', '2026-12-25')
            ->assertJsonPath('doc_status', 'released');

        $freshLc = $lc->fresh();
        $this->assertSame('Green Delta Insurance', $freshLc->insurer_name);
        $this->assertSame('Intertek', $freshLc->psi_agency);
        $this->assertSame('000483356-0202', $freshLc->bank_bin);

        // LC Attachment Upload: rejects bad mime (422), 403 without trade.lc, uploads PDF & downloads privately
        $badFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');
        $this->post("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/attachments", [
            'file' => $badFile,
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(422)
            ->assertJsonPath('error', 'refused');

        $pdfFile = UploadedFile::fake()->createWithContent('lc-copy.pdf', '%PDF-1.4 sample lc scan');
        $this->post("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/attachments", [
            'file' => $pdfFile,
            'label' => 'Bank LC Copy',
        ], $this->bearer($this->tokenFor($manager)))
            ->assertStatus(403)
            ->assertJsonPath('error', 'no_permission');

        $uploaded = $this->post("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/attachments", [
            'file' => $pdfFile,
            'label' => 'Bank LC Copy',
        ], $this->bearer($this->tokenFor($owner)))
            ->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonCount(1, 'attachments')
            ->assertJsonPath('attachments.0.label', 'Bank LC Copy')
            ->assertJsonPath('attachments.0.filename', 'lc-copy.pdf');

        $attId = (int) $uploaded->json('attachments.0.id');
        $this->assertDatabaseHas('lc_file_attachments', [
            'id' => $attId,
            'company_id' => $company->id,
            'lc_file_id' => $lc->id,
        ]);

        // Download returns exact bytes
        $dl = $this->get("/api/v1/app/office/warehouse/lc-files/{$company->id}/{$lc->id}/attachments/{$attId}", $this->bearer($this->tokenFor($owner)));
        $dl->assertOk();
        $this->assertSame('%PDF-1.4 sample lc scan', $dl->getContent());

        // Non-trade company cannot download -> 404
        $this->getJson("/api/v1/app/office/warehouse/lc-files/{$nonTrade->id}/{$lc->id}/attachments/{$attId}", $this->bearer($this->tokenFor($owner)))
            ->assertStatus(404);
    }

    // ------------------------------------------------------------------ Fixtures

    /** @return array{0: Purchase, 1: LcFile, 2: Product, 3: Shipment, 4: Container} */
    private function seedImportGraph(Company $company): array
    {
        return app(CompanyContext::class)->within($company, function () use ($company): array {
            $warehouse = Warehouse::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => 'MAIN'],
                ['name' => 'Dhaka Main Warehouse', 'is_active' => true, 'is_default' => true],
            );
            $supplier = Supplier::query()->create([
                'company_id' => $company->id,
                'name' => 'Ningbo Machinery Co.',
                'company_name' => 'Ningbo Machinery Ltd.',
                'phone' => '+86-574-8888',
                'address' => 'Ningbo, Zhejiang, China',
                'is_active' => true,
            ]);
            $product = Product::query()->create([
                'company_id' => $company->id,
                'name' => 'Circular Knitting Machine',
                'sku' => 'CKM-30',
                'cost_price' => 1000,
                'price' => 2500,
                'sale_price' => 2500,
                'stock' => 0,
                'unit' => 'pcs',
                'reorder_level' => 2,
                'vat_rate' => 0,
                'status' => Product::STATUS_AVAILABLE,
                'is_active' => true,
            ]);
            $purchase = Purchase::query()->create([
                'company_id' => $company->id,
                'warehouse_id' => $warehouse->id,
                'supplier_id' => $supplier->id,
                'purchase_number' => 'PO-2026-041',
                'purchase_date' => '2026-12-01',
                'lc_number' => 'LC-2026-009',
                'lc_date' => '2026-12-02',
                'delivery_terms' => 'CFR CHATTOGRAM BY SEA',
                'country_of_origin' => 'CHINA',
                'port_of_loading' => 'NINGBO, CHINA',
                'port_of_discharge' => 'CHATTOGRAM SEAPORT',
                'status' => Purchase::STATUS_CHITTAGONG_ARRIVED,
            ]);
            PurchaseItem::query()->create([
                'company_id' => $company->id,
                'purchase_id' => $purchase->id,
                'product_id' => $product->id,
                'quantity' => 10,
                'unit_cost' => 10000,
                'subtotal' => 100000,
                'fob_unit_price_usd' => 100,
            ]);
            $purchase->syncTotalsAndStock();

            $lc = LcFile::query()->create([
                'company_id' => $company->id,
                'purchase_id' => $purchase->id,
                'stage' => 'on_vessel',
                'doc_status' => 'awaiting_docs',
                'lc_bank' => 'NCC Bank Gulshan Branch',
                'lc_value_usd' => 1000,
                'exchange_rate' => 120,
                'vessel_name' => 'MV BAY EXPRESS',
                'bl_number' => 'BL-998877',
                'eta' => '2026-12-12',
            ]);

            $container = Container::query()->create([
                'company_id' => $company->id,
                'container_number' => 'MSKU-445566',
                'shipping_line' => 'MAERSK',
                'origin' => 'Ningbo',
                'destination' => 'Chattogram',
                'status' => 'in_transit',
                'estimated_arrival' => '2026-12-12',
            ]);

            $shipment = Shipment::query()->create([
                'company_id' => $company->id,
                'purchase_id' => $purchase->id,
                'container_id' => $container->id,
                'tracking_number' => 'SHP-2026-01',
                'carrier' => 'MAERSK',
                'transport_mode' => 'sea',
                'status' => 'in_transit',
                'shipped_at' => '2026-11-25',
                'estimated_arrival' => '2026-12-12',
            ]);

            $account = Account::query()->create([
                'company_id' => $company->id,
                'name' => 'Main Bank',
                'type' => 'bank',
                'opening_balance' => 500000,
                'current_balance' => 500000,
                'is_active' => true,
            ]);
            SupplierPayment::query()->create([
                'company_id' => $company->id,
                'supplier_id' => $supplier->id,
                'account_id' => $account->id,
                'amount' => 25000,
                'payment_date' => '2026-12-03',
                'method' => 'bank_transfer',
                'for_supplier_account' => true,
                'reference' => 'TT-4411',
            ]);

            return [$purchase->fresh(), $lc->fresh(), $product->fresh(), $shipment->fresh(), $container->fresh()];
        });
    }

    private function company(string $name, bool $tradePortal = false): Company
    {
        static $seq = 1;

        return Company::query()->create([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid(),
            'invoice_prefix' => 'C'.($seq++),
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
