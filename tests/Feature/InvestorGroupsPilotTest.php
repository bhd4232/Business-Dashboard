<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvestorGroupsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Investor Group Pilot Co', 'slug' => 'investor-group-pilot-co', 'invoice_prefix' => 'IGP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function group(): InvestorGroup
    {
        $group = InvestorGroup::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Group',
            'cycle_months' => 2,
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 10,
            'company_share_percent' => 50,
            'status' => 'open',
            'notes' => 'Pilot group notes.',
            'created_by' => $this->user->getKey(),
        ]);
        $investor = Investor::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Member',
            'phone' => '01711000077',
            'nid_number' => '1479939603',
        ]);
        $group->members()->create([
            'company_id' => $this->company->getKey(),
            'investor_id' => $investor->getKey(),
            'amount' => 250000,
            'invested_at' => '2026-11-01',
            'payment_method' => 'bank',
            'status' => 'active',
            'received_by' => $this->user->getKey(),
        ]);

        return $group;
    }

    public function test_investor_groups_list_uses_compact_rows_and_phone_cards(): void
    {
        $group = $this->group();

        $this->get('/admin/investments/investor-groups')
            ->assertOk()
            ->assertSee($group->name)
            ->assertSee($group->group_code)
            ->assertSee('zz-list-page')
            ->assertSee('zz-group-card', false);
    }

    public function test_investor_group_view_create_and_edit_use_the_shared_cards(): void
    {
        $group = $this->group();

        $this->get('/admin/investments/investor-groups/'.$group->getKey())
            ->assertOk()
            ->assertSee('View '.$group->name)
            ->assertSee('Group details')
            ->assertSee('Active deposits')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/investments/investor-groups/create')
            ->assertOk()
            ->assertSee('Group')
            ->assertSee('Profit split (%) and accounts')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/investments/investor-groups/'.$group->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }
}
