<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerPayoutRequest;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResellersPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Reseller Pilot Co',
            'slug' => 'reseller-pilot-co',
            'invoice_prefix' => 'RPC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function reseller(string $status, string $name, string $phone): Customer
    {
        return Customer::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => $name,
            'business_name' => $name.' Shop',
            'phone' => $phone,
            'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
            'reseller_status' => $status,
            'reseller_slug' => $status === 'approved' ? strtolower(str_replace(' ', '-', $name)) : null,
            'is_active' => true,
        ]);
    }

    public function test_resellers_list_has_kpis_tabs_compact_rows_and_phone_cards(): void
    {
        $pending = $this->reseller('pending', 'Pending Shop', '01711110001');
        $approved = $this->reseller('approved', 'Approved Shop', '01711110002');
        $this->reseller('rejected', 'Rejected Shop', '01711110003');

        ResellerPayoutRequest::query()->create([
            'company_id' => $this->company->getKey(),
            'customer_id' => $approved->getKey(),
            'amount' => 1200,
            'method' => 'bkash',
            'account_details' => '01711110002',
            'status' => ResellerPayoutRequest::STATUS_REQUESTED,
        ]);

        $html = $this->get('/admin/resellers/resellers')
            ->assertOk()
            ->assertSee('Active resellers')
            ->assertSee('Pending withdrawals')
            ->assertSee('Commission due')
            ->assertSee('Reseller sales this month')
            ->assertSee('All')
            ->assertSee('Pending')
            ->assertSee('Approved')
            ->assertSee('Rejected')
            ->assertSee($pending->name)
            ->assertSee($approved->name)
            ->assertSee('zz-list-page')
            ->assertSee('zz-reseller-card', false)
            ->getContent();

        $this->assertStringContainsString('zz-ol-cards', $html);
        $this->assertStringContainsString('zz-reseller-card-status', $html);
    }

    public function test_reseller_view_and_edit_pages_use_the_shared_cards(): void
    {
        $reseller = $this->reseller('approved', 'View Shop', '01711110004');

        $this->get('/admin/resellers/resellers/'.$reseller->getKey())
            ->assertOk()
            ->assertSee('View Shop')
            ->assertSee('Deposit')
            ->assertSee('Commission due')
            ->assertSee('Store orders')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/resellers/resellers/'.$reseller->getKey().'/edit')
            ->assertOk()
            ->assertSee('Applicant')
            ->assertSee('Reseller')
            ->assertSee('zz-pv zz-pf-card', false)
            ->assertSee('Save changes');
    }

    public function test_reseller_trash_uses_the_shared_list_and_restore_action(): void
    {
        $reseller = $this->reseller('approved', 'Trash Shop', '01711110005');
        $reseller->delete();

        $this->get('/admin/resellers/resellers/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-reseller-card', false)
            ->assertSee('Trash Shop')
            ->assertSee('Restore');
    }
}
