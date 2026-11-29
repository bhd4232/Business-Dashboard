<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\InvestmentProject;
use App\Models\ProjectSettlement;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectSettlementsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Settlement Pilot Co', 'slug' => 'settlement-pilot-co', 'invoice_prefix' => 'STP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function settlement(string $basis = ProjectSettlement::BASIS_SALES): ProjectSettlement
    {
        $project = InvestmentProject::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Settlement Project',
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => '2026-09-01',
            'end_date' => '2026-10-31',
            'target_amount' => 500000,
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 10,
            'company_share_percent' => 50,
            'status' => 'closed',
        ]);

        return ProjectSettlement::query()->create([
            'company_id' => $this->company->getKey(),
            'project_id' => $project->getKey(),
            'total_revenue' => 520000,
            'total_cost' => 375000,
            'net_profit' => 145000,
            'investor_pool_amount' => 58000,
            'channel_partner_amount' => 0,
            'company_net_amount' => 87000,
            'annualized_return_percent' => 87,
            'rate_per_lac' => 14500,
            'outcome' => 'profit',
            'basis' => $basis,
            'status' => 'confirmed',
            'settled_by' => $this->user->getKey(),
            'settled_at' => '2026-11-17 12:00:00',
        ]);
    }

    public function test_project_settlements_list_uses_compact_rows_and_phone_cards(): void
    {
        $settlement = $this->settlement();

        $this->get('/admin/investments/project-settlements')
            ->assertOk()
            ->assertSee($settlement->project->name)
            ->assertSee('zz-list-page')
            ->assertSee('zz-settlement-card', false);
    }

    public function test_project_settlement_view_uses_the_shared_summary_and_distribution_cards(): void
    {
        $settlement = $this->settlement();

        $this->get('/admin/investments/project-settlements/'.$settlement->getKey())
            ->assertOk()
            ->assertSee('View Settlement #'.$settlement->getKey())
            ->assertSee('Settlement summary')
            ->assertSee('Distribution')
            ->assertSee('Gross Profit')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);
    }

    public function test_a_hand_entered_settlement_hides_the_selling_and_gross_profit_figures(): void
    {
        $settlement = $this->settlement(ProjectSettlement::BASIS_MANUAL);

        $this->get('/admin/investments/project-settlements/'.$settlement->getKey())
            ->assertOk()
            ->assertSee('Profit entered by hand')
            ->assertDontSee('Gross Profit');
    }
}
