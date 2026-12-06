<?php

namespace Tests\Feature;

use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\StockMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StockMovementsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Warehouse $warehouse;

    private Product $product;

    private StockMovement $movement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Stock Movement Pilot Co', 'slug' => 'stock-movement-pilot-co', 'invoice_prefix' => 'SMP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->warehouse = Warehouse::query()->where('company_id', $this->company->getKey())->sole();
        $this->product = Product::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Ledger Product',
            'sku' => 'PILOT-LEDGER-1',
            'price' => 100,
            'sale_price' => 100,
            'stock' => 0,
            'is_active' => true,
        ]);
        StockMovement::query()->create([
            'warehouse_id' => $this->warehouse->getKey(),
            'product_id' => $this->product->getKey(),
            'type' => 'opening',
            'quantity' => 10,
        ]);
        $this->movement = StockMovement::query()->create([
            'warehouse_id' => $this->warehouse->getKey(),
            'product_id' => $this->product->getKey(),
            'type' => 'sale',
            'quantity' => 3,
            'reason' => 'Pilot sale',
        ]);
    }

    public function test_stock_movement_list_uses_compact_rows_and_phone_cards(): void
    {
        $this->get(StockMovementResource::getUrl('index'))
            ->assertOk()
            ->assertSee($this->product->name)
            ->assertSee('zz-list-page')
            ->assertSee('zz-movement-card', false)
            ->assertSee(__('Add movement'))
            ->assertSee(__('Stock impact'))
            ->assertSee(__('Sale'));
    }

    public function test_stock_movement_view_uses_the_compact_ledger_card(): void
    {
        $this->get(StockMovementResource::getUrl('view', ['record' => $this->movement]))
            ->assertOk()
            ->assertSee(__('Stock movement').' #'.$this->movement->getKey())
            ->assertSee($this->product->name)
            ->assertSee(__('Movement details'))
            ->assertSee(__('No note'))
            ->assertSee('zz-stock-movement-page', false)
            ->assertSee('zz-movement-media', false)
            ->assertSee('zz-movement-kv', false);
    }

    public function test_stock_movement_create_and_edit_use_the_shared_cards_and_actions(): void
    {
        $this->get(StockMovementResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('Movement details'))
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get(StockMovementResource::getUrl('edit', ['record' => $this->movement]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_the_transfer_stock_action_still_transfers_from_the_dialog(): void
    {
        $second = Warehouse::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Transfer Destination',
            'code' => 'TRANSFER-2',
            'is_active' => true,
        ]);

        Livewire::test(ListStockMovements::class)
            ->callAction('transferStock', data: [
                'from_warehouse_id' => $this->warehouse->getKey(),
                'to_warehouse_id' => $second->getKey(),
                'product_id' => $this->product->getKey(),
                'quantity' => 2,
                'note' => 'Dialog transfer',
            ])
            ->assertHasNoActionErrors();

        $service = app(StockMovementService::class);

        $this->assertSame(5, $service->stockForProductInWarehouse($this->product->getKey(), $this->warehouse->getKey()));
        $this->assertSame(2, $service->stockForProductInWarehouse($this->product->getKey(), $second->getKey()));
    }

    public function test_the_transfer_stock_action_stays_available_and_the_list_has_no_bulk_delete(): void
    {
        Livewire::test(ListStockMovements::class)
            ->assertActionExists('transferStock')
            ->assertCanSeeTableRecords([$this->movement])
            ->assertTableBulkActionDoesNotExist('delete');
    }
}
