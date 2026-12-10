<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuppliersPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Supplier Pilot Co', 'slug' => 'supplier-pilot-co', 'invoice_prefix' => 'SPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function supplier(string $name = 'Pilot Supplier'): Supplier
    {
        return Supplier::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => $name,
            'company_name' => $name.' Ltd',
            'phone' => '01711110001',
            'email' => 'supplier@example.test',
            'opening_balance' => 45000,
            'is_active' => true,
        ]);
    }

    public function test_suppliers_list_has_compact_rows_phone_cards_and_no_new_kpi_strip(): void
    {
        $supplier = $this->supplier('Shenzhen Trading');

        $this->get('/admin/purchasing/suppliers')
            ->assertOk()
            ->assertSee('Shenzhen Trading')
            ->assertSee('Shenzhen Trading Ltd')
            ->assertSee('45,000')
            ->assertSee('zz-list-page')
            ->assertSee('zz-supplier-card', false)
            ->assertDontSee('Open purchases');
    }

    public function test_supplier_view_create_and_edit_pages_use_the_shared_cards(): void
    {
        $supplier = $this->supplier();

        $this->get('/admin/purchasing/suppliers/'.$supplier->getKey())
            ->assertOk()
            ->assertSee('Pilot Supplier')
            ->assertSee('Current balance')
            ->assertSee('Supplier account')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/purchasing/suppliers/create')
            ->assertOk()
            ->assertSee('Supplier Information')
            ->assertSee('Trade & Banking Details')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/purchasing/suppliers/'.$supplier->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_supplier_trash_uses_the_shared_list_and_restore_action(): void
    {
        $supplier = $this->supplier('Trash Supplier');
        $supplier->delete();

        $this->get('/admin/purchasing/suppliers/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-supplier-card', false)
            ->assertSee('Trash Supplier')
            ->assertSee('Restore');
    }
}
