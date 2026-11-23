<?php

namespace Tests\Feature;

use App\Filament\Resources\Purchases\Pages\CreatePurchase;
use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;
use Tests\Concerns\InDefaultCompany;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;
    use InDefaultCompany;

    public function test_create_purchase_form_saves_items_without_null_cost_column_error(): void
    {
        $company = Company::query()->create(['name' => 'Livewire Co', 'slug' => 'livewire-co', 'invoice_prefix' => 'LWC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);

        $supplier = Supplier::query()->create(['name' => 'Livewire Supplier']);
        $product = Product::query()->create([
            'name' => 'Livewire Product',
            'sku' => 'PUR-LW-001',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
        ]);

        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);

        Livewire::test(CreatePurchase::class)
            ->fillForm([
                'supplier_id' => $supplier->id,
                'purchase_date' => now()->toDateString(),
                'status' => 'draft',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 50],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = PurchaseItem::query()->where('product_id', $product->id)->firstOrFail();

        $this->assertSame(2, $item->quantity);
        $this->assertSame('50.00', $item->unit_cost);
        $this->assertSame('0.00', $item->allocated_cost);
        $this->assertSame('50.00', $item->landed_unit_cost);
    }

    public function test_received_purchase_updates_totals_stock_and_supplier_balance(): void
    {
        $supplier = Supplier::query()->create([
            'name' => 'Test Supplier',
            'opening_balance' => 100,
        ]);

        $product = Product::query()->create([
            'name' => 'Test Product',
            'sku' => 'PUR-001',
            'price' => 150,
            'sale_price' => 150,
            'stock' => 0,
        ]);

        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->id,
            'purchase_date' => now(),
            'discount' => 10,
            'vat' => 5,
            'freight_to_ctg' => 20,
            'duty' => 30,
            'custom_costs' => [
                ['label' => 'Warehouse Charge', 'amount' => 40],
            ],
            'paid_amount' => 20,
            'status' => 'received',
            'update_cost_price' => true,
        ]);

        PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_cost' => 50,
        ]);

        $this->assertSame('150.00', $purchase->refresh()->subtotal);
        $this->assertSame('235.00', $purchase->total_amount);
        $this->assertSame('215.00', $purchase->due_amount);
        $this->assertSame(240.0, $purchase->landedCostTotal());
        $this->assertSame('90.00', PurchaseItem::query()->where('purchase_id', $purchase->id)->value('allocated_cost'));
        $this->assertSame('80.00', PurchaseItem::query()->where('purchase_id', $purchase->id)->value('landed_unit_cost'));
        $this->assertSame(3, $product->refresh()->stock);
        $this->assertSame('80.00', $product->cost_price);
        $this->assertSame('315.00', $supplier->refresh()->current_balance);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'purchase',
            'reference_type' => Purchase::class,
            'reference_id' => $purchase->id,
            'quantity' => 3,
        ]);
    }

    public function test_purchase_landed_cost_is_distributed_by_item_subtotal(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Landed Supplier']);
        $firstProduct = Product::query()->create([
            'name' => 'First Product',
            'sku' => 'LANDED-001',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
        ]);
        $secondProduct = Product::query()->create([
            'name' => 'Second Product',
            'sku' => 'LANDED-002',
            'price' => 200,
            'sale_price' => 200,
            'stock' => 0,
        ]);

        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->id,
            'purchase_date' => now(),
            'freight_to_ctg' => 30,
            'duty' => 70,
            'status' => 'received',
            'update_cost_price' => true,
        ]);

        $firstItem = PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $firstProduct->id,
            'quantity' => 2,
            'unit_cost' => 50,
        ]);
        $secondItem = PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $secondProduct->id,
            'quantity' => 1,
            'unit_cost' => 100,
        ]);

        $this->assertSame(300.0, $purchase->refresh()->landedCostTotal());
        $this->assertSame('50.00', $firstItem->refresh()->allocated_cost);
        $this->assertSame('75.00', $firstItem->landed_unit_cost);
        $this->assertSame('50.00', $secondItem->refresh()->allocated_cost);
        $this->assertSame('150.00', $secondItem->landed_unit_cost);
        $this->assertSame('75.00', $firstProduct->refresh()->cost_price);
        $this->assertSame('150.00', $secondProduct->refresh()->cost_price);
    }

    public function test_purchase_tracks_lc_pi_and_ci_documents(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Document Supplier']);

        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-06-13',
            'lc_number' => 'LC-2026-001',
            'lc_date' => '2026-06-14',
            'pi_number' => 'PI-2026-001',
            'pi_date' => '2026-06-15',
            'ci_number' => 'CI-2026-001',
            'ci_date' => '2026-06-16',
            'status' => 'draft',
        ]);

        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'lc_number' => 'LC-2026-001',
            'pi_number' => 'PI-2026-001',
            'ci_number' => 'CI-2026-001',
        ]);

        $this->assertSame('2026-06-14', $purchase->refresh()->lc_date->toDateString());
        $this->assertSame('2026-06-15', $purchase->pi_date->toDateString());
        $this->assertSame('2026-06-16', $purchase->ci_date->toDateString());
    }

    public function test_coming_soon_purchase_products_can_be_ensured(): void
    {
        Product::ensureComingSoonPurchaseProducts();

        $this->assertDatabaseHas('products', [
            'name' => 'Machine Purchase',
            'status' => Product::STATUS_COMING_SOON,
            'is_active' => false,
        ]);

        $this->assertSame(count(Product::COMING_SOON_PURCHASE_PRODUCTS), Product::query()
            ->where('status', Product::STATUS_COMING_SOON)
            ->count());
    }

    public function test_draft_purchase_does_not_increase_stock_until_received(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Test Supplier']);
        $product = Product::query()->create([
            'name' => 'Test Product',
            'sku' => 'PUR-002',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
        ]);

        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->id,
            'purchase_date' => now(),
            'status' => 'draft',
        ]);

        PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => 4,
            'unit_cost' => 25,
        ]);

        $this->assertSame(0, $product->refresh()->stock);
        $this->assertSame(0, StockMovement::query()->count());

        $purchase->update(['status' => 'received']);

        $this->assertSame(4, $product->refresh()->stock);
        $this->assertSame(1, StockMovement::query()->count());
    }

    public function test_cancelling_received_purchase_removes_stock_movement(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Test Supplier']);
        $product = Product::query()->create([
            'name' => 'Test Product',
            'sku' => 'PUR-003',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
        ]);

        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->id,
            'purchase_date' => now(),
            'status' => 'received',
        ]);

        PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_cost' => 30,
        ]);

        $this->assertSame(2, $product->refresh()->stock);

        $purchase->update(['status' => 'cancelled']);

        $this->assertSame(0, $product->refresh()->stock);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_received_purchase_cannot_be_cancelled_when_stock_would_be_negative(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Test Supplier']);
        $product = Product::query()->create([
            'name' => 'Test Product',
            'sku' => 'PUR-004',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
        ]);

        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->id,
            'purchase_date' => now(),
            'status' => 'received',
        ]);

        PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_cost' => 30,
        ]);

        StockMovement::query()->create([
            'product_id' => $product->id,
            'type' => 'sale',
            'quantity' => 1,
        ]);

        $this->expectException(ValidationException::class);

        $purchase->update(['status' => 'cancelled']);
    }
}
