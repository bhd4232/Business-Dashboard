<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockPool;
use App\Services\AccountBalanceService;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockPoolTest extends TestCase
{
    use RefreshDatabase;

    public function test_selling_in_the_non_source_company_updates_shared_live_stock_in_both_companies(): void
    {
        [$source, $mirror] = $this->createPooledProducts(openingStock: 20);

        $sale = StockMovement::query()->create([
            'product_id' => $mirror->id,
            'type' => 'sale',
            'quantity' => 5,
        ]);

        $this->assertSame(15, $source->refresh()->stock);
        $this->assertSame(15, $mirror->refresh()->stock);

        // The mirror's own ledger nets to zero (pass-through): the sale
        // (-5) is offset by an auto-generated transfer (+5).
        $mirrorTransfer = StockMovement::withoutGlobalScopes()
            ->where('product_id', $mirror->id)
            ->where('type', 'transfer')
            ->where('reference_type', StockMovement::class)
            ->where('reference_id', $sale->id)
            ->first();

        $this->assertNotNull($mirrorTransfer);
        $this->assertSame(5, $mirrorTransfer->quantity);

        // The source carries the real, negative effect instead.
        $sourceTransfer = StockMovement::withoutGlobalScopes()
            ->where('product_id', $source->id)
            ->where('type', 'transfer')
            ->where('reference_type', StockMovement::class)
            ->where('reference_id', $sale->id)
            ->first();

        $this->assertNotNull($sourceTransfer);
        $this->assertSame(-5, $sourceTransfer->quantity);
    }

    public function test_sale_in_the_non_source_company_is_blocked_when_the_shared_pool_is_insufficient(): void
    {
        [, $mirror] = $this->createPooledProducts(openingStock: 3);

        $this->expectException(ValidationException::class);

        // The mirror's OWN ledger has zero movements of its own — this must
        // still be blocked because it checks the pool's combined total, not
        // just this product's own (empty) history.
        StockMovement::query()->create([
            'product_id' => $mirror->id,
            'type' => 'sale',
            'quantity' => 5,
        ]);
    }

    public function test_deleting_the_triggering_sale_removes_the_mirrored_transfer_and_restores_stock(): void
    {
        [$source, $mirror] = $this->createPooledProducts(openingStock: 20);

        $sale = StockMovement::query()->create([
            'product_id' => $mirror->id,
            'type' => 'sale',
            'quantity' => 5,
        ]);

        $this->assertSame(15, $source->refresh()->stock);

        $sale->delete();

        $this->assertSame(20, $source->refresh()->stock);
        $this->assertSame(20, $mirror->refresh()->stock);

        $this->assertSame(
            0,
            StockMovement::withoutGlobalScopes()->where('type', 'transfer')->count(),
        );
    }

    public function test_selling_directly_against_the_source_product_does_not_create_a_transfer(): void
    {
        [$source] = $this->createPooledProducts(openingStock: 20);

        app(CompanyContext::class)->set($source->company);

        StockMovement::query()->create([
            'product_id' => $source->id,
            'type' => 'sale',
            'quantity' => 5,
        ]);

        $this->assertSame(
            0,
            StockMovement::withoutGlobalScopes()->where('type', 'transfer')->count(),
        );
    }

    public function test_inventory_value_counts_each_shared_pool_once_across_all_companies(): void
    {
        // Pool 1: the source is the first member. Both rows show the pool's 20 pieces.
        [$source, $mirror] = $this->createPooledProducts(openingStock: 20);
        $source->update(['cost_price' => 100]);
        $mirror->update(['cost_price' => 150]);

        // Pool 2: the source is not the first member.
        $retail = $this->createProduct($mirror->company, 'CABLE-R', costPrice: 70);
        $wholesale = $this->createProduct($source->company, 'CABLE-W', costPrice: 40);
        $pool = StockPool::query()->create(['source_product_id' => $wholesale->id]);
        $retail->update(['stock_pool_id' => $pool->id]);
        $wholesale->update(['stock_pool_id' => $pool->id]);
        StockMovement::query()->create(['product_id' => $wholesale->id, 'type' => 'opening', 'quantity' => 5]);

        // Not pooled: always counted.
        $this->createProduct($source->company, 'OWN-W', costPrice: 10, stock: 3);
        $this->createProduct($mirror->company, 'OWN-R', costPrice: 25, stock: 4);

        $balances = app(AccountBalanceService::class);

        // All companies: each pool once, at its source's cost price (20x100 + 5x40 + 3x10 + 4x25).
        $this->assertSame(2330.0, $balances->inventoryValue(null));

        // One company: the whole pool stock at that company's own cost price.
        $this->assertSame(2230.0, $balances->inventoryValue($source->company_id));
        $this->assertSame(3450.0, $balances->inventoryValue($mirror->company_id));

        // The Inventory Value account in the all-companies view shows the same figure.
        app(CompanyContext::class)->all();
        $this->assertSame(2330.0, Account::query()->where('system_key', 'inventory_value')->firstOrFail()->balance());
    }

    public function test_inventory_value_counts_a_pool_at_its_first_member_when_the_source_is_not_there(): void
    {
        [$source, $mirror] = $this->createPooledProducts(openingStock: 20);
        $mirror->update(['cost_price' => 150]);
        $later = $this->createProduct($mirror->company, 'SHARED-001-X', costPrice: 90, stock: 20);
        $later->update(['stock_pool_id' => $mirror->stock_pool_id]);

        // The app refuses to Trash a pool's source, so the row is marked directly.
        Product::query()->withoutGlobalScopes()->whereKey($source->id)->update(['deleted_at' => now()]);

        $this->assertSame(3000.0, app(AccountBalanceService::class)->inventoryValue(null));
    }

    private function createProduct(Company $company, string $sku, float $costPrice, int $stock = 0): Product
    {
        app(CompanyContext::class)->set($company);

        return Product::query()->create([
            'name' => $sku,
            'sku' => $sku,
            'price' => 500,
            'sale_price' => 500,
            'cost_price' => $costPrice,
            'stock' => $stock,
        ]);
    }

    /** @return array{0: Product, 1: Product} [source, mirror] */
    private function createPooledProducts(int $openingStock): array
    {
        $international = Company::query()->create([
            'name' => 'ZamZam International',
            'slug' => 'zamzam-international-pool-test',
            'invoice_prefix' => 'ZINT',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        $gadget = Company::query()->create([
            'name' => 'ZamZam Gadget',
            'slug' => 'zamzam-gadget-pool-test',
            'invoice_prefix' => 'ZGDT',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        app(CompanyContext::class)->set($international);
        $source = Product::query()->create([
            'name' => 'Shared Widget',
            'sku' => 'SHARED-001',
            'price' => 500,
            'sale_price' => 500,
            'stock' => 0,
        ]);

        app(CompanyContext::class)->set($gadget);
        $mirror = Product::query()->create([
            'name' => 'Shared Widget (Retail)',
            'sku' => 'SHARED-001-R',
            'price' => 600,
            'sale_price' => 600,
            'stock' => 0,
        ]);

        $pool = StockPool::query()->create(['source_product_id' => $source->id]);
        $source->update(['stock_pool_id' => $pool->id]);
        $mirror->update(['stock_pool_id' => $pool->id]);

        app(CompanyContext::class)->set($international);
        StockMovement::query()->create([
            'product_id' => $source->id,
            'type' => 'opening',
            'quantity' => $openingStock,
        ]);

        app(CompanyContext::class)->set($gadget);

        return [$source->refresh(), $mirror->refresh()];
    }
}
