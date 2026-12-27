<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\Api\MobileApp\OfficeAccountsImportsController;
use App\Http\Middleware\AuthenticateMobileApp;
use App\Http\Middleware\ForceJsonResponse;
use App\Models\Company;
use App\Models\LandedCostLine;
use App\Models\LcFile;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** CEO Accounts phase 2: the money of each import (docs/mobile-app/ACCOUNTS-PLAN.md "ধাপ ২"). */
class MobileAppAccountsImportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        // The routes below are the "hook lines" for routes/api.php (office group). Until they are
        // added there, the test registers the same two routes itself; afterwards this block can go.
        if (! Route::has('test.accounts.imports')) {
            Route::prefix('api/v1/app/office')
                ->middleware(['throttle:120,1', ForceJsonResponse::class, AuthenticateMobileApp::class.':office'])
                ->group(function (): void {
                    Route::get('accounts/imports', [OfficeAccountsImportsController::class, 'index'])->name('test.accounts.imports');
                    Route::get('accounts/imports/{company}/{purchase}', [OfficeAccountsImportsController::class, 'show'])->whereNumber(['company', 'purchase']);
                });
            app('router')->getRoutes()->refreshNameLookups();
        }
    }

    public function test_owner_sees_invoice_paid_due_costs_and_cost_per_piece(): void
    {
        $company = $this->company('Tasneem');
        $owner = $this->staffOf($company, 'super_admin');
        [$purchase] = $this->seedImport($company, paid: 30000);

        $this->getJson("/api/v1/app/office/accounts/imports?company_id={$company->id}", $this->bearer($owner))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('filter', 'open')
            ->assertJsonPath('can.cost_price', true)
            ->assertJsonPath('totals.open_count', 1)
            ->assertJsonPath('totals.open_total', '105000.00')
            ->assertJsonPath('totals.paid', '30000.00')
            ->assertJsonPath('totals.due', '75000.00')
            ->assertJsonPath('items.0.id', $purchase->id)
            ->assertJsonPath('items.0.supplier', 'Ningbo Machinery Co.')
            ->assertJsonPath('items.0.due', '75000.00')
            ->assertJsonPath('items.0.lc_stage_label', 'On vessel');

        $detail = $this->getJson("/api/v1/app/office/accounts/imports/{$company->id}/{$purchase->id}", $this->bearer($owner))
            ->assertOk()
            ->assertJsonPath('money.subtotal', '100000.00')
            // The ERP's total holds the China-to-BD costs (PurchaseWorkflowService::sync()).
            ->assertJsonPath('money.total', '105000.00')
            ->assertJsonPath('money.paid', '30000.00')
            ->assertJsonPath('money.due', '75000.00')
            ->assertJsonPath('costs.0.label', 'Duty')
            ->assertJsonPath('costs.0.amount', '5000.00')
            ->assertJsonPath('costs_total', '5000.00')
            ->assertJsonPath('lc.goods_bdt', '120000.00')
            ->assertJsonPath('lc.costs', '8000.00')
            ->assertJsonPath('lc.total', '128000.00')
            ->assertJsonPath('lc.per_unit', '12800.00')
            ->assertJsonPath('lc.lines.0.amount', '8000.00')
            ->assertJsonPath('items.0.quantity', 10)
            ->assertJsonPath('items.0.unit_cost', '10000.00')
            ->assertJsonPath('items.0.lc_landed_unit', '12800.00')
            ->assertJsonPath('items.0.selling_price', '25000.00');

        // The purchase's own landed unit cost is the ERP's figure (PurchaseWorkflowService::sync()), passed as it is.
        $this->assertSame(number_format((float) $purchase->fresh()->items->first()->landed_unit_cost, 2, '.', ''), $detail->json('items.0.landed_unit_cost'));
        $this->assertSame(number_format($purchase->fresh()->landedCostTotal(), 2, '.', ''), $detail->json('landed_total'));
    }

    public function test_cost_figures_follow_the_cost_price_rule_and_access_is_checked(): void
    {
        $company = $this->company('Tasneem');
        $other = $this->company('Other');
        $accountant = $this->staffOf($company, 'accountant'); // accounts + purchasing view, no cost price
        $stock = $this->staffOf($company, 'inventory_staff'); // purchasing view, no accounts
        $sales = $this->staffOf($company, 'sales_staff');
        $outsider = $this->staffOf($other, 'accountant');
        [$purchase] = $this->seedImport($company, paid: 0);

        $this->getJson("/api/v1/app/office/accounts/imports/{$company->id}/{$purchase->id}", $this->bearer($accountant))
            ->assertOk()
            ->assertJsonPath('can.cost_price', false)
            ->assertJsonPath('money.due', '105000.00')
            ->assertJsonPath('lc.per_unit', null)
            ->assertJsonPath('items.0.unit_cost', null)
            ->assertJsonPath('items.0.landed_unit_cost', null)
            ->assertJsonPath('items.0.lc_landed_unit', null)
            ->assertJsonPath('items.0.selling_price', '25000.00');

        $this->getJson('/api/v1/app/office/accounts/imports', $this->bearer($stock))->assertForbidden();
        $this->getJson('/api/v1/app/office/accounts/imports', $this->bearer($sales))->assertForbidden();

        $this->getJson("/api/v1/app/office/accounts/imports?company_id={$company->id}", $this->bearer($outsider))->assertNotFound();
        $this->getJson("/api/v1/app/office/accounts/imports/{$company->id}/{$purchase->id}", $this->bearer($outsider))->assertNotFound();
        $this->getJson("/api/v1/app/office/accounts/imports/{$other->id}/{$purchase->id}", $this->bearer($outsider))->assertNotFound();
    }

    public function test_filters_received_and_cancelled_imports(): void
    {
        $company = $this->company('Tasneem');
        $owner = $this->staffOf($company, 'super_admin');
        [$open] = $this->seedImport($company, paid: 0);
        [$received] = $this->seedImport($company, paid: 105000, number: 'PO-2026-050');
        [$cancelled] = $this->seedImport($company, paid: 0, number: 'PO-2026-051');
        Purchase::withoutGlobalScopes()->whereKey($received->id)->update(['status' => Purchase::STATUS_RECEIVED]);
        Purchase::withoutGlobalScopes()->whereKey($cancelled->id)->update(['status' => Purchase::STATUS_CANCELLED]);

        $this->getJson("/api/v1/app/office/accounts/imports?company_id={$company->id}", $this->bearer($owner))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $open->id);
        $this->getJson("/api/v1/app/office/accounts/imports?company_id={$company->id}&filter=all", $this->bearer($owner))
            ->assertOk()->assertJsonCount(2, 'items');
        $this->getJson("/api/v1/app/office/accounts/imports?company_id={$company->id}&filter=due", $this->bearer($owner))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('totals.due_count', 1);
    }

    /** @return array{0: Purchase} */
    private function seedImport(Company $company, float $paid, string $number = 'PO-2026-041'): array
    {
        return app(CompanyContext::class)->within($company, function () use ($company, $paid, $number): array {
            $warehouse = Warehouse::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => 'MAIN'],
                ['name' => 'Main', 'is_active' => true, 'is_default' => true],
            );
            $supplier = Supplier::query()->firstOrCreate(['company_id' => $company->id, 'name' => 'Ningbo Machinery Co.'], ['is_active' => true]);
            $product = Product::query()->create([
                'company_id' => $company->id, 'name' => 'Circular Knitting Machine', 'sku' => 'CKM-'.uniqid(),
                'cost_price' => 1000, 'price' => 25000, 'sale_price' => 25000, 'stock' => 0, 'unit' => 'pcs',
                'reorder_level' => 2, 'vat_rate' => 0, 'status' => Product::STATUS_AVAILABLE, 'is_active' => true,
            ]);
            $purchase = Purchase::query()->create([
                'company_id' => $company->id, 'warehouse_id' => $warehouse->id, 'supplier_id' => $supplier->id,
                'purchase_number' => $number, 'purchase_date' => '2026-12-01',
                'status' => Purchase::STATUS_CHITTAGONG_ARRIVED, 'paid_amount' => $paid, 'duty' => 5000,
            ]);
            PurchaseItem::query()->create([
                'company_id' => $company->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id,
                'quantity' => 10, 'unit_cost' => 10000, 'subtotal' => 100000, 'fob_unit_price_usd' => 100,
            ]);
            $purchase->syncTotalsAndStock();
            $lc = LcFile::query()->create([
                'company_id' => $company->id, 'purchase_id' => $purchase->id, 'stage' => 'on_vessel',
                'doc_status' => 'awaiting_docs', 'lc_value_usd' => 1000, 'exchange_rate' => 120,
            ]);
            LandedCostLine::query()->create(['company_id' => $company->id, 'lc_file_id' => $lc->id, 'kind' => 'duty', 'label' => 'Customs duty', 'source' => 'cnf_agent', 'amount' => 8000]);

            return [$purchase->fresh()];
        });
    }

    private function company(string $name): Company
    {
        static $seq = 1;

        return Company::query()->create([
            'name' => $name, 'slug' => strtolower($name).'-'.uniqid(), 'invoice_prefix' => 'I'.($seq++),
            'currency' => 'BDT', 'is_active' => true, 'trade_portal_enabled' => true,
        ]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->attach($company->id, ['role' => $role, 'is_default' => true]);

        return $user;
    }

    /** @return array<string, string> */
    private function bearer(User $user): array
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return ['Authorization' => 'Bearer '.$plain];
    }
}
