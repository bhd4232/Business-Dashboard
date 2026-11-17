<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\InvestmentProject;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvestmentProjectsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Investment Pilot Co', 'slug' => 'investment-pilot-co', 'invoice_prefix' => 'IPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function project(array $attributes = []): InvestmentProject
    {
        return InvestmentProject::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Machine Import',
            'deal_reference' => 'Pilot deal',
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 120,
            'start_date' => '2026-10-01',
            'end_date' => '2027-01-29',
            'target_amount' => 1000000,
            'company_contribution_amount' => 0,
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 10,
            'company_share_percent' => 50,
            'status' => 'open',
            'description' => 'Pilot investment project.',
            ...$attributes,
        ]);
    }

    public function test_investment_projects_list_uses_compact_rows_and_phone_cards(): void
    {
        $project = $this->project();

        $this->get('/admin/investments/investment-projects')
            ->assertOk()
            ->assertSee($project->name)
            ->assertSee('zz-list-page')
            ->assertSee('zz-project-card', false)
            ->assertDontSee('Capital base vs landed cost');
    }

    public function test_investment_project_view_create_and_edit_use_the_shared_cards(): void
    {
        $project = $this->project();

        $this->get('/admin/investments/investment-projects/'.$project->getKey())
            ->assertOk()
            ->assertSee('View '.$project->name)
            ->assertSee('Funding')
            ->assertSee('Money and direct costs')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/investments/investment-projects/create')
            ->assertOk()
            ->assertSee('Project Details')
            ->assertSee('Profit Split (%)')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/investments/investment-projects/'.$project->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_investment_project_trash_uses_the_shared_card_language(): void
    {
        $project = $this->project();
        $project->delete();

        $this->get('/admin/investments/investment-projects/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-project-card', false)
            ->assertSee('Restore');
    }
}
