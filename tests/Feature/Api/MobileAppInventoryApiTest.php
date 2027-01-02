<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Company;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobileAppInventoryApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_inventory_staff_views_adjusts_and_transfers_stock(): void
    {
        $company = $this->company('ZamZam');
        $staff = $this->staffOf($company, 'inventory_staff');
        $token = $this->tokenFor($staff);

        [$main, $branch, $product] = app(CompanyContext::class)->within($company, function () use ($company): array {
            $w1 = Warehouse::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'MAIN'], ['name' => 'Main Warehouse', 'is_active' => true, 'is_default' => true]);
            $w2 = Warehouse::query()->create(['company_id' => $company->id, 'name' => 'Chittagong', 'code' => 'CTG', 'is_active' => true, 'is_default' => false]);
            $p = Product::query()->create([
                'company_id' => $company->id,
                'name' => 'Solar Fan',
                'sku' => 'SF-100',
                'cost_price' => 500,
                'price' => 1200,
                'sale_price' => 1200,
                'stock' => 0,
                'unit' => 'pcs',
                'reorder_level' => 5,
                'vat_rate' => 0,
                'status' => Product::STATUS_AVAILABLE,
                'is_active' => true,
            ]);
            $p->setStockFromProductForm(20);

            return [$w1, $w2, $p->fresh()];
        });

        // List stock
        $this->getJson('/api/v1/app/office/inventory/stock', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('in_stock_count', 1)
            ->assertJsonPath('items.0.stock', 20);

        // Adjust damage (-2)
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/adjust", [
            'product_id' => $product->id,
            'warehouse_id' => $main->id,
            'type' => 'damage',
            'quantity' => 2,
            'reason' => 'Broken blade',
        ], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('stock', 18);

        // Same warehouse transfer refused
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/transfer", [
            'product_id' => $product->id,
            'from_warehouse_id' => $main->id,
            'to_warehouse_id' => $main->id,
            'quantity' => 3,
        ], $this->bearer($token))->assertStatus(422)->assertJsonPath('error', 'refused');

        // Transfer 5 from Main to Chittagong
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/transfer", [
            'product_id' => $product->id,
            'from_warehouse_id' => $main->id,
            'to_warehouse_id' => $branch->id,
            'quantity' => 5,
            'note' => 'Branch restock',
        ], $this->bearer($token))->assertOk();

        // Filter by branch warehouse shows 5
        $this->getJson("/api/v1/app/office/inventory/stock?warehouse_id={$branch->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items.0.stock', 5);
    }

    /** Count (ERP audit A7): the counted figure is sent, the server books the difference in that warehouse only. */
    public function test_counting_a_shelf_books_the_difference_in_that_warehouse(): void
    {
        $company = $this->company('ZamZam');
        $token = $this->tokenFor($this->staffOf($company, 'inventory_staff'));

        [$main, $branch, $product] = app(CompanyContext::class)->within($company, function () use ($company): array {
            $w1 = Warehouse::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'MAIN'], ['name' => 'Main Warehouse', 'is_active' => true, 'is_default' => true]);
            $w2 = Warehouse::query()->create(['company_id' => $company->id, 'name' => 'Chittagong', 'code' => 'CTG', 'is_active' => true, 'is_default' => false]);
            $p = Product::query()->create([
                'company_id' => $company->id, 'name' => 'Solar Fan', 'sku' => 'SF-300', 'cost_price' => 500, 'price' => 1200,
                'sale_price' => 1200, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 5, 'vat_rate' => 0,
                'status' => Product::STATUS_AVAILABLE, 'is_active' => true,
            ]);
            $p->setStockFromProductForm(20);

            return [$w1, $w2, $p->fresh()];
        });
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/transfer", [
            'product_id' => $product->id, 'from_warehouse_id' => $main->id, 'to_warehouse_id' => $branch->id, 'quantity' => 5,
        ], $this->bearer($token))->assertOk();

        // Chittagong holds 5; 3 are found on its shelf: -2 there, Main untouched.
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/adjust", [
            'product_id' => $product->id, 'warehouse_id' => $branch->id, 'type' => 'count', 'counted' => 3, 'reason' => 'Monthly count',
        ], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('difference', -2)
            ->assertJsonPath('stock', 18)
            ->assertJsonPath('message', 'Counted 3, the books said 5: -2 recorded.');

        $stock = app(\App\Services\StockMovementService::class);
        $this->assertSame(3, app(CompanyContext::class)->within($company, fn () => $stock->stockForProductInWarehouse($product->id, $branch->id)));
        $this->assertSame(15, app(CompanyContext::class)->within($company, fn () => $stock->stockForProductInWarehouse($product->id, $main->id)));
        $last = app(CompanyContext::class)->within($company, fn () => StockMovement::query()->latest('id')->first());
        $this->assertSame('adjustment', $last->type);
        $this->assertSame('Monthly count', $last->reason);

        // Same count again: nothing to book. No figure: refused.
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/adjust", [
            'product_id' => $product->id, 'warehouse_id' => $branch->id, 'type' => 'count', 'counted' => 3, 'reason' => 'Again',
        ], $this->bearer($token))->assertStatus(422)->assertJsonPath('message', 'The count already matches the stock.');
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/adjust", [
            'product_id' => $product->id, 'warehouse_id' => $branch->id, 'type' => 'count', 'reason' => 'No figure',
        ], $this->bearer($token))->assertStatus(422);
        // A plain adjustment still needs its quantity.
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/adjust", [
            'product_id' => $product->id, 'warehouse_id' => $main->id, 'type' => 'adjustment', 'reason' => 'No figure',
        ], $this->bearer($token))->assertStatus(422);
    }

    /** The stock card: pieces per warehouse and every movement with what it left on the shelf (ERP item ledger). */
    public function test_stock_card_shows_each_warehouse_and_the_running_balance(): void
    {
        $company = $this->company('ZamZam');
        $other = $this->company('Other');
        $token = $this->tokenFor($this->staffOf($company, 'inventory_staff'));

        [$main, $branch, $product] = app(CompanyContext::class)->within($company, function () use ($company): array {
            $w1 = Warehouse::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'MAIN'], ['name' => 'Main Warehouse', 'is_active' => true, 'is_default' => true]);
            $w2 = Warehouse::query()->create(['company_id' => $company->id, 'name' => 'Chittagong', 'code' => 'CTG', 'is_active' => true, 'is_default' => false]);
            $p = Product::query()->create([
                'company_id' => $company->id, 'name' => 'Solar Fan', 'sku' => 'SF-200', 'cost_price' => 500, 'price' => 1200,
                'sale_price' => 1200, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 5, 'vat_rate' => 0,
                'status' => Product::STATUS_AVAILABLE, 'is_active' => true,
            ]);
            $p->setStockFromProductForm(20);

            return [$w1, $w2, $p->fresh()];
        });

        $this->postJson("/api/v1/app/office/inventory/{$company->id}/adjust", [
            'product_id' => $product->id, 'warehouse_id' => $main->id, 'type' => 'damage', 'quantity' => 2, 'reason' => 'Broken blade',
        ], $this->bearer($token))->assertOk();
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/transfer", [
            'product_id' => $product->id, 'from_warehouse_id' => $main->id, 'to_warehouse_id' => $branch->id, 'quantity' => 5,
        ], $this->bearer($token))->assertOk();

        $card = $this->getJson("/api/v1/app/office/inventory/{$company->id}/products/{$product->id}/card", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('product.stock', 18)
            ->assertJsonPath('has_balance', true)
            ->assertJsonPath('more', 0);

        $perWarehouse = collect($card->json('warehouses'))->pluck('stock', 'name');
        $this->assertSame(13, $perWarehouse['Main Warehouse']);
        $this->assertSame(5, $perWarehouse['Chittagong']);

        $rows = $card->json('movements');
        $this->assertSame(18, $rows[0]['balance_after'], 'The newest movement leaves what is on the shelf now.');
        $oldest = end($rows);
        $this->assertSame(20, $oldest['quantity']);
        $this->assertSame(20, $oldest['balance_after']);
        $damage = collect($rows)->firstWhere('quantity', -2);
        $this->assertSame(18, $damage['balance_after']);
        $this->assertSame('Broken blade', $damage['reason']);
        $this->assertSame(array_sum(array_column($rows, 'quantity')), 18);

        // One warehouse: only its movements, and its own balance.
        $this->getJson("/api/v1/app/office/inventory/{$company->id}/products/{$product->id}/card?warehouse_id={$branch->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'movements')
            ->assertJsonPath('movements.0.quantity', 5)
            ->assertJsonPath('movements.0.balance_after', 5)
            ->assertJsonPath('movements.0.type_label', 'Warehouse transfer')
            ->assertJsonPath('movements.0.reference', null);

        // Another company's product, or a company this person does not work in: not found.
        $this->getJson("/api/v1/app/office/inventory/{$other->id}/products/{$product->id}/card", $this->bearer($token))->assertNotFound();
        $otherToken = $this->tokenFor($this->staffOf($other, 'inventory_staff'));
        $this->getJson("/api/v1/app/office/inventory/{$other->id}/products/{$product->id}/card", $this->bearer($otherToken))->assertNotFound();
    }

    public function test_purchases_advance_suppliers_and_ceo_warehouse_tile_work(): void
    {
        $company = $this->company('ZamZam');
        $company->forceFill(['ims_enabled' => true, 'ims_domain' => 'inv.example.test'])->save();
        $ceo = $this->staffOf($company, 'super_admin');
        $token = $this->tokenFor($ceo);

        [$product, $supplier, $purchase] = app(CompanyContext::class)->within($company, function () use ($company): array {
            $w = Warehouse::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'MAIN'], ['name' => 'Main', 'is_active' => true, 'is_default' => true]);
            $p = Product::query()->create([
                'company_id' => $company->id,
                'name' => 'Mini Quran',
                'sku' => 'MQ-1',
                'cost_price' => 300,
                'price' => 700,
                'sale_price' => 700,
                'stock' => 0,
                'unit' => 'pcs',
                'reorder_level' => 2,
                'vat_rate' => 0,
                'status' => Product::STATUS_AVAILABLE,
                'is_active' => true,
            ]);
            $p->setStockFromProductForm(10);

            $s = Supplier::query()->create([
                'company_id' => $company->id,
                'name' => 'Shenzhen Trade',
                'phone' => '01800000111',
                'is_active' => true,
            ]);

            $pur = Purchase::query()->create([
                'company_id' => $company->id,
                'warehouse_id' => $w->id,
                'supplier_id' => $s->id,
                'purchase_date' => now()->toDateString(),
                'status' => Purchase::STATUS_WAREHOUSE_UNLOADED,
            ]);

            PurchaseItem::query()->create([
                'company_id' => $company->id,
                'purchase_id' => $pur->id,
                'product_id' => $p->id,
                'quantity' => 15,
                'unit_cost' => 300,
            ]);

            return [$p, $s, $pur->fresh()];
        });

        // O20 live CEO home warehouse tile: both in_stock and in_transit are true
        $this->getJson('/api/v1/app/office/home', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('warehouse_in_stock', true)
            ->assertJsonPath('warehouse_in_transit', true);

        // Purchases list & detail
        $this->getJson('/api/v1/app/office/purchases?in_transit=1', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items.0.id', $purchase->id)
            ->assertJsonPath('items.0.in_transit', true);

        $this->getJson("/api/v1/app/office/purchases/{$company->id}/{$purchase->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('status', Purchase::STATUS_WAREHOUSE_UNLOADED)
            ->assertJsonPath('allowed_transitions.0.key', Purchase::STATUS_RECEIVED);

        // Advance to received -> books +15 stock (10 -> 25) and clears in_transit
        $this->postJson("/api/v1/app/office/purchases/{$company->id}/{$purchase->id}/advance", [
            'status' => Purchase::STATUS_RECEIVED,
            'note' => 'All cartons counted',
        ], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('status', Purchase::STATUS_RECEIVED);

        $this->assertSame(25, (int) $product->fresh()->stock);

        // Owner 2026-12-26: the day of a step already done can be corrected.
        $day = now()->subDays(6)->toDateString();
        $this->postJson("/api/v1/app/office/purchases/{$company->id}/{$purchase->id}/step-date", [
            'status' => Purchase::STATUS_FACTORY_PICKUP,
            'date' => $day,
        ], $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('flow.1.date', $day)
            ->assertJsonPath('flow.1.can_edit', true);

        $this->getJson('/api/v1/app/office/home', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('warehouse_in_stock', true)
            ->assertJsonPath('warehouse_in_transit', false);

        // Suppliers list
        $this->getJson('/api/v1/app/office/suppliers?q=Shenzhen', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items.0.id', $supplier->id);

        // Permission guard: sales_staff may view stock (inventory.view) but cannot adjust/transfer or view purchases/suppliers
        $sales = $this->staffOf($company, 'sales_staff');
        $salesToken = $this->tokenFor($sales);
        $this->getJson('/api/v1/app/office/inventory/stock', $this->bearer($salesToken))->assertOk();
        $this->postJson("/api/v1/app/office/inventory/{$company->id}/adjust", [
            'product_id' => $product->id, 'type' => 'damage', 'quantity' => 1, 'reason' => 'Test',
        ], $this->bearer($salesToken))->assertStatus(403);
        $this->getJson('/api/v1/app/office/purchases', $this->bearer($salesToken))->assertStatus(403);
        $this->getJson('/api/v1/app/office/suppliers', $this->bearer($salesToken))->assertStatus(403);
    }

    public function test_a_purchase_leaves_the_factory_without_a_bank_copy_only_when_asked_to(): void
    {
        $company = $this->company('Factory Co');
        $company->forceFill(['ims_enabled' => true, 'ims_domain' => 'factory.example.test'])->save();
        $token = $this->tokenFor($this->staffOf($company, 'super_admin'));
        $purchase = app(CompanyContext::class)->within($company, function () use ($company): Purchase {
            $supplier = Supplier::query()->create(['company_id' => $company->id, 'name' => 'Factory', 'phone' => '01700000000']);

            return Purchase::query()->create([
                'company_id' => $company->id, 'supplier_id' => $supplier->id,
                'status' => Purchase::STATUS_FACTORY_PICKUP, 'transport_mode' => 'sea',
            ]);
        });
        $base = "/api/v1/app/office/purchases/{$company->id}/{$purchase->id}";

        // Owner 2026-12-26: the copy is asked for, but not every import has one.
        $this->getJson($base, $this->bearer($token))->assertOk()->assertJsonPath('needs_bank_copy', true);
        $this->postJson("{$base}/advance", ['status' => Purchase::STATUS_CHINA_PORT_SHIPPED], $this->bearer($token))
            ->assertStatus(422)->assertJsonPath('message', 'No LC or TT copy is saved yet. Upload it, or choose to move without it.');
        $this->postJson("{$base}/advance", ['status' => Purchase::STATUS_CHINA_PORT_SHIPPED, 'without_bank_copy' => true], $this->bearer($token))
            ->assertOk()->assertJsonPath('status', Purchase::STATUS_CHINA_PORT_SHIPPED)->assertJsonPath('needs_bank_copy', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'purchase.bank_copy_skipped', 'auditable_id' => $purchase->id]);
    }

    public function test_stock_list_keeps_to_one_company_and_filters_by_category(): void
    {
        $zamzam = $this->company('ZamZam');
        $tasneem = $this->company('Tasneem');
        $ceo = $this->staffOf($zamzam, 'inventory_staff');
        $ceo->companies()->syncWithoutDetaching([$tasneem->id => ['role' => 'inventory_staff', 'is_default' => false]]);
        $token = $this->tokenFor($ceo);

        $make = function (Company $company, string $name, ?int $categoryId): void {
            app(CompanyContext::class)->within($company, fn () => Product::query()->create([
                'company_id' => $company->id, 'category_id' => $categoryId, 'name' => $name, 'sku' => strtoupper(substr($name, 0, 3)).uniqid(),
                'cost_price' => 10, 'price' => 20, 'sale_price' => 20, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 0,
                'vat_rate' => 0, 'status' => Product::STATUS_AVAILABLE, 'is_active' => true,
            ]));
        };
        $gifts = app(CompanyContext::class)->within($zamzam, fn () => Category::query()->create(['company_id' => $zamzam->id, 'name' => 'Gifts', 'slug' => 'gifts-'.uniqid(), 'is_active' => true]));
        $make($zamzam, 'Prayer Mat', $gifts->id);
        $make($zamzam, 'Tasbih', null);
        $make($tasneem, 'Knitting Yarn', null);

        $this->getJson("/api/v1/app/office/inventory/stock?company_id={$zamzam->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('categories.0.id', $gifts->id)
            ->assertJsonPath('categories.0.count', 1);

        $this->getJson("/api/v1/app/office/inventory/stock?company_id={$zamzam->id}&category_id={$gifts->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.name', 'Prayer Mat');

        // A company the person does not belong to is not found.
        $other = $this->company('Other');
        $this->getJson("/api/v1/app/office/inventory/stock?company_id={$other->id}", $this->bearer($token))->assertNotFound();
    }

    public function test_stock_rows_carry_the_website_picture_and_short_text(): void
    {
        $company = $this->company('ZamZam');
        $token = $this->tokenFor($this->staffOf($company, 'inventory_staff'));

        app(CompanyContext::class)->within($company, function () use ($company): void {
            $base = ['company_id' => $company->id, 'cost_price' => 10, 'price' => 20, 'sale_price' => 20, 'stock' => 5, 'unit' => 'pcs',
                'reorder_level' => 0, 'vat_rate' => 0, 'status' => Product::STATUS_AVAILABLE, 'is_active' => true];
            Product::query()->create([...$base, 'name' => 'A Prayer Mat', 'sku' => 'MAT1', 'image' => 'products/prayer-mat.jpg', 'short_description' => '<p>Soft   <b>velvet</b> mat</p>']);
            Product::query()->create([...$base, 'name' => 'B Tasbih', 'sku' => 'TAS1']);
        });

        $items = $this->getJson('/api/v1/app/office/inventory/stock', $this->bearer($token))->assertOk()->json('items');
        $mat = collect($items)->firstWhere('name', 'A Prayer Mat');
        $tasbih = collect($items)->firstWhere('name', 'B Tasbih');

        $this->assertStringEndsWith('prayer-mat.jpg', (string) $mat['image_url']);
        $this->assertStringStartsWith('http', (string) $mat['image_url']);
        $this->assertSame('Soft velvet mat', $mat['short_description']);
        // No website picture: no picture on the card.
        $this->assertNull($tasbih['image_url']);
        $this->assertNull($tasbih['short_description']);
    }

    private function company(string $name): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => strtolower($name).'-'.uniqid(),
            'currency' => 'BDT',
            'is_active' => true,
        ]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->id => ['role' => $role, 'is_default' => true]]);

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
