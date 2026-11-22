<?php

namespace Tests\Feature;

use App\Filament\Pages\WarehouseStockReport;
use App\Filament\Pages\WarehouseTransferHistory;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantWarehouseStock;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseStatusTransition;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\PurchaseWorkflowService;
use App\Services\StockMovementService;
use App\Services\WarehouseTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class WarehouseStockTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Warehouse $main;

    private Warehouse $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Warehouse Stock Co',
            'slug' => 'warehouse-stock-'.Str::random(6),
            'invoice_prefix' => 'WSC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->main = Warehouse::query()->where('company_id', $this->company->getKey())->sole();
        $this->second = Warehouse::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Second Warehouse',
            'code' => 'SECOND',
            'is_active' => true,
        ]);
    }

    public function test_stock_is_counted_per_warehouse_and_the_product_total_is_their_sum(): void
    {
        $product = $this->product('Split Stock Item');

        $this->movement($product, $this->main, 'opening', 10);
        $this->movement($product, $this->second, 'purchase', 5);
        $this->movement($product, $this->second, 'sale', 2);

        $this->assertSame(10, $this->stockIn($product, $this->main));
        $this->assertSame(3, $this->stockIn($product, $this->second));
        $this->assertSame(13, (int) $product->fresh()->stock);
    }

    public function test_a_sale_from_a_warehouse_without_stock_is_refused(): void
    {
        $product = $this->product('Elsewhere Stock Item');
        $this->movement($product, $this->main, 'opening', 10);

        $this->expectException(ValidationException::class);

        $this->movement($product, $this->second, 'sale', 1);
    }

    public function test_variant_stock_is_split_per_warehouse(): void
    {
        $product = $this->product('Variation Item', ['has_variants' => true]);
        $variant = ProductVariant::query()->create([
            'company_id' => $this->company->getKey(),
            'product_id' => $product->getKey(),
            'sku' => 'VAR-1',
            'options' => ['Size' => 'M'],
            'stock' => 5,
            'is_active' => true,
        ]);

        $this->assertSame(5, ProductVariantWarehouseStock::stockFor($variant->getKey(), $this->main->getKey()));

        $this->movement($product, $this->second, 'adjustment', 3, $variant);
        $this->movement($product, $this->second, 'sale', 2, $variant);

        $this->assertSame(5, ProductVariantWarehouseStock::stockFor($variant->getKey(), $this->main->getKey()));
        $this->assertSame(1, ProductVariantWarehouseStock::stockFor($variant->getKey(), $this->second->getKey()));
        $this->assertSame(6, (int) $variant->fresh()->stock);
        $this->assertSame(6, (int) $product->fresh()->stock);
    }

    public function test_a_purchase_walks_the_eight_steps_and_only_receiving_books_stock(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Flow Supplier']);
        $product = $this->product('Flow Item');
        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->getKey(),
            'warehouse_id' => $this->second->getKey(),
            'status' => Purchase::STATUS_DRAFT,
        ]);
        PurchaseItem::query()->create([
            'purchase_id' => $purchase->getKey(),
            'product_id' => $product->getKey(),
            'quantity' => 7,
            'unit_cost' => 100,
        ]);

        $service = app(PurchaseWorkflowService::class);

        foreach (array_slice(Purchase::FLOW, 0, -1) as $status) {
            $service->transition($purchase->refresh(), $status);
            $this->assertSame(0, StockMovement::query()->where('product_id', $product->getKey())->sum('quantity'));
        }

        $service->transition($purchase->refresh(), Purchase::STATUS_RECEIVED);

        $this->assertSame(Purchase::STATUS_RECEIVED, $purchase->fresh()->status);
        $this->assertSame(7, $this->stockIn($product, $this->second));
        $this->assertSame(7, (int) StockMovement::query()->where('product_id', $product->getKey())->sum('quantity'));
        $this->assertSame(count(Purchase::FLOW), PurchaseStatusTransition::query()->where('purchase_id', $purchase->getKey())->count());
    }

    public function test_a_purchase_cannot_skip_a_step(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Skip Supplier']);
        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->getKey(),
            'status' => Purchase::STATUS_DRAFT,
        ]);

        $this->expectException(ValidationException::class);

        app(PurchaseWorkflowService::class)->transition($purchase, Purchase::STATUS_RECEIVED);
    }

    public function test_new_purchases_and_orders_default_to_the_default_warehouse(): void
    {
        $supplier = Supplier::query()->create(['name' => 'Default Supplier']);
        $purchase = Purchase::query()->create(['supplier_id' => $supplier->getKey()]);
        $order = Order::query()->create([
            'customer_name' => 'Walk-in',
            'status' => Order::STATUS_DRAFT,
        ]);

        $this->assertSame($this->main->getKey(), $purchase->warehouse_id);
        $this->assertSame($this->main->getKey(), $order->warehouse_id);
    }

    public function test_a_warehouse_with_stock_history_cannot_be_deleted(): void
    {
        $product = $this->product('Guarded Warehouse Item');
        $this->movement($product, $this->second, 'opening', 1);

        $this->expectException(ValidationException::class);

        $this->second->delete();
    }

    public function test_stock_can_be_transferred_between_warehouses(): void
    {
        $product = $this->product('Transfer Item');
        $this->movement($product, $this->main, 'opening', 10);

        app(WarehouseTransferService::class)->transfer($product, null, $this->main, $this->second, 4, 'Shelf move');

        $this->assertSame(6, $this->stockIn($product, $this->main));
        $this->assertSame(4, $this->stockIn($product, $this->second));
        $this->assertSame(10, (int) $product->fresh()->stock);
        $this->assertSame(2, StockMovement::query()->where('reference_type', 'warehouse_transfer')->count());

        $legs = StockMovement::query()->where('reference_type', 'warehouse_transfer')->get();
        $this->assertNotNull($legs->first()->transfer_group);
        $this->assertSame($legs->first()->transfer_group, $legs->last()->transfer_group);
        $this->assertSame($this->second->name, $legs->first()->transferIn?->warehouse?->name);
    }

    public function test_a_transfer_cannot_take_more_than_the_source_warehouse_holds(): void
    {
        $product = $this->product('Transfer Guard Item');
        $this->movement($product, $this->main, 'opening', 2);

        $this->expectException(ValidationException::class);

        app(WarehouseTransferService::class)->transfer($product, null, $this->main, $this->second, 3);
    }

    public function test_the_stock_by_warehouse_page_opens_and_lists_products(): void
    {
        $product = $this->product('Report Item');
        $this->movement($product, $this->second, 'opening', 4);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->withSession(['current_company_id' => $this->company->getKey()]);

        Livewire::test(WarehouseStockReport::class)
            ->assertOk()
            ->assertSee('Stock by warehouse')
            ->assertSee('Report Item')
            ->assertSee('zz-list-page', false)
            ->assertSeeHtml('zz-stock-report-card')
            ->set('tableFilters.warehouse_id.value', $this->second->getKey())
            ->assertSet('tableFilters.warehouse_id.value', $this->second->getKey());
    }

    public function test_the_stock_by_warehouse_page_filters_low_stock_in_the_selected_warehouse(): void
    {
        $low = $this->product('Low Stock Item', ['reorder_level' => 5]);
        $this->movement($low, $this->second, 'opening', 2);

        $healthy = $this->product('Healthy Stock Item', ['reorder_level' => 5]);
        $this->movement($healthy, $this->second, 'opening', 9);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->withSession(['current_company_id' => $this->company->getKey()]);

        Livewire::test(WarehouseStockReport::class)
            ->set('tableFilters.warehouse_id.value', $this->second->getKey())
            ->filterTable('low_stock', true)
            ->assertCanSeeTableRecords([$low])
            ->assertCanNotSeeTableRecords([$healthy]);
    }

    public function test_transfer_history_shows_the_source_and_destination_of_each_transfer(): void
    {
        $product = $this->product('History Item');
        $this->movement($product, $this->main, 'opening', 8);

        app(WarehouseTransferService::class)->transfer($product, null, $this->main, $this->second, 3, 'Move to the shop');

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->withSession(['current_company_id' => $this->company->getKey()]);

        Livewire::test(WarehouseTransferHistory::class)
            ->assertOk()
            ->assertSee('Transfer history')
            ->assertSee('History Item')
            ->assertSee('Main Warehouse')
            ->assertSee('Second Warehouse')
            ->assertSee('Move to the shop')
            ->assertSee('zz-list-page', false)
            ->assertSeeHtml('zz-transfer-card');
    }

    private function product(string $name, array $extra = []): Product
    {
        return Product::query()->create([
            'name' => $name,
            'sku' => 'SKU-'.Str::random(6),
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
            ...$extra,
        ]);
    }

    private function movement(Product $product, Warehouse $warehouse, string $type, int $quantity, ?ProductVariant $variant = null): StockMovement
    {
        return StockMovement::query()->create([
            'company_id' => $this->company->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'product_id' => $product->getKey(),
            'product_variant_id' => $variant?->getKey(),
            'type' => $type,
            'quantity' => $quantity,
            'reason' => in_array($type, ['adjustment', 'damage'], true) ? 'Test movement' : null,
        ]);
    }

    private function stockIn(Product $product, Warehouse $warehouse): int
    {
        return app(StockMovementService::class)
            ->stockForProductInWarehouse((int) $product->getKey(), (int) $warehouse->getKey());
    }
}
