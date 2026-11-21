<?php

namespace Tests\Feature;

use App\Filament\Resources\Warehouses\WarehouseResource;
use App\Models\Company;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehousesPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Warehouse $main;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Warehouse Pilot Co', 'slug' => 'warehouse-pilot-co', 'invoice_prefix' => 'WHP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->main = Warehouse::query()->where('company_id', $this->company->getKey())->sole();
    }

    private function secondWarehouse(array $attributes = []): Warehouse
    {
        return Warehouse::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Chattogram Warehouse',
            'code' => 'CTG-01',
            'address' => 'Plot 12, CDA Avenue, Chattogram',
            'contact_person' => 'Md. Rafiqul Islam',
            'phone' => '01811223344',
            'is_active' => true,
            ...$attributes,
        ]);
    }

    public function test_warehouse_list_uses_compact_rows_and_phone_cards(): void
    {
        $warehouse = $this->secondWarehouse();

        $this->get(WarehouseResource::getUrl('index'))
            ->assertOk()
            ->assertSee($warehouse->name)
            ->assertSee('zz-list-page')
            ->assertSee('zz-warehouse-card', false)
            ->assertSee(__('Add warehouse'))
            ->assertSee(__('Contact'));
    }

    public function test_warehouse_create_and_edit_use_the_shared_cards(): void
    {
        $warehouse = $this->secondWarehouse();

        $this->get(WarehouseResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('Warehouse details'))
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get(WarehouseResource::getUrl('edit', ['record' => $warehouse]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_warehouse_trash_uses_the_shared_list_and_phone_card(): void
    {
        $warehouse = $this->secondWarehouse();
        $warehouse->delete();

        $this->get(WarehouseResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-warehouse-card', false)
            ->assertSee(__('Restore'));
    }

    public function test_the_default_warehouse_has_no_delete_action_menu(): void
    {
        $this->assertFalse(WarehouseResource::canDelete($this->main));
        $this->assertTrue(WarehouseResource::canDelete($this->secondWarehouse()));
    }
}
