<?php

namespace Tests\Feature;

use App\Filament\Ims\Office\Resources\ProjectReports\Pages\ListProjectReports;
use App\Filament\Ims\Office\Resources\ProjectReports\Pages\TrashedProjectReports;
use App\Filament\Resources\InvestmentProjects\Pages\EditInvestmentProject;
use App\Filament\Resources\InvestmentProjects\Pages\ListInvestmentProjects;
use App\Filament\Resources\InvestmentProjects\Pages\TrashedInvestmentProjects;
use App\Filament\Resources\InvestmentProjects\RelationManagers\CostItemsRelationManager;
use App\Filament\Resources\InvestmentProjects\RelationManagers\MilestonesRelationManager;
use App\Filament\Resources\InvestorDrafts\Pages\ListInvestorDrafts;
use App\Filament\Resources\InvestorDrafts\Pages\TrashedInvestorDrafts;
use App\Models\Account;
use App\Models\FundSource;
use App\Models\InvestmentProject;
use App\Models\InvestorDraft;
use App\Models\ProjectCostItem;
use App\Models\ProjectReport;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\LinkedRecordsGuard;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner answer 2026-11-07 (docs/delete-and-trash-plan.md, phase T6d): everything
 * in IMS that can be deleted goes to Trash first and can be restored. A record
 * the books rely on is still refused (rows in Trash count), and the rows that
 * are used up by a workflow (a confirmed draft) are still removed for good.
 */
class ImsTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($company);
        $this->session(['current_company_id' => $company->getKey()]);
    }

    public function test_an_empty_project_goes_to_trash_and_comes_back(): void
    {
        $project = $this->project('P-EMPTY');

        Livewire::actingAs($this->admin)
            ->test(ListInvestmentProjects::class)
            ->callTableBulkAction('delete', [$project], data: ['confirmation' => 'DELETE'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSoftDeleted($project);
        $this->assertNull(InvestmentProject::query()->find($project->id));

        Livewire::actingAs($this->admin)
            ->test(TrashedInvestmentProjects::class)
            ->assertCanSeeTableRecords([$project])
            ->callTableAction('restore', $project)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($project);
    }

    public function test_a_project_whose_milestone_is_in_trash_is_still_held(): void
    {
        $project = $this->project('P-HELD');
        $milestone = $project->milestones()->create(['company_id' => $project->company_id, 'title' => 'Ordered', 'sort' => 0]);
        $milestone->delete();

        $this->assertStringContainsString('Project Milestones (1)', (string) app(LinkedRecordsGuard::class)->refusal($project));
    }

    public function test_a_milestone_goes_to_the_projects_trash_and_is_restored_from_it(): void
    {
        $project = $this->project('P-MILE');
        $milestone = $project->milestones()->create(['company_id' => $project->company_id, 'title' => 'Shipped', 'sort' => 1]);
        $params = ['ownerRecord' => $project, 'pageClass' => EditInvestmentProject::class];

        Livewire::actingAs($this->admin)
            ->test(MilestonesRelationManager::class, $params)
            ->callTableAction('delete', $milestone, data: ['confirmation' => 'Shipped'])
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted($milestone);

        Livewire::actingAs($this->admin)
            ->test(MilestonesRelationManager::class, $params)
            ->assertCanNotSeeTableRecords([$milestone])
            ->set('showTrash', true)
            ->assertCanSeeTableRecords([$milestone])
            ->callTableAction('restore', $milestone)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($milestone);
    }

    public function test_a_cost_item_goes_to_trash_and_comes_back(): void
    {
        $project = $this->project('P-COST');
        $cost = ProjectCostItem::query()->create(['project_id' => $project->id, 'category' => 'local_expense', 'label' => 'Delivery', 'amount' => 7500]);
        $params = ['ownerRecord' => $project, 'pageClass' => EditInvestmentProject::class];

        Livewire::actingAs($this->admin)
            ->test(CostItemsRelationManager::class, $params)
            ->callTableAction('delete', $cost, data: ['confirmation' => 'Delivery'])
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted($cost);

        Livewire::actingAs($this->admin)
            ->test(CostItemsRelationManager::class, $params)
            ->set('showTrash', true)
            ->assertCanSeeTableRecords([$cost])
            ->callTableAction('restore', $cost);

        $this->assertNotSoftDeleted($cost);
    }

    public function test_a_discarded_draft_goes_to_trash_and_can_be_restored(): void
    {
        $draft = InvestorDraft::query()->create([
            'company_id' => $this->admin->defaultCompany()->id,
            'batch_id' => 'batch-1',
            'source' => InvestorDraft::SOURCE_TEXT,
            'name' => 'Rahim Uddin',
        ]);

        Livewire::actingAs($this->admin)
            ->test(ListInvestorDrafts::class)
            ->callTableAction('delete', $draft, data: ['confirmation' => 'Rahim Uddin'])
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted($draft);

        Livewire::actingAs($this->admin)
            ->test(TrashedInvestorDrafts::class)
            ->assertCanSeeTableRecords([$draft])
            ->callTableAction('restore', $draft);

        $this->assertNotSoftDeleted($draft);
    }

    public function test_a_draft_report_goes_to_trash_and_a_published_one_never_does(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('office'));

        $project = $this->project('P-REP');
        $draft = ProjectReport::query()->create(['company_id' => $project->company_id, 'project_id' => $project->id, 'title' => 'May report']);
        $published = ProjectReport::query()->create(['company_id' => $project->company_id, 'project_id' => $project->id, 'title' => 'April report']);
        ProjectReport::query()->whereKey($published->id)->update(['status' => ProjectReport::STATUS_PUBLISHED]);

        Livewire::actingAs($this->admin)
            ->test(ListProjectReports::class)
            ->callTableAction('delete', $draft, data: ['confirmation' => 'May report'])
            ->assertHasNoTableActionErrors()
            ->assertTableActionHidden('delete', $published->refresh());

        $this->assertSoftDeleted($draft);
        $this->assertNotSoftDeleted($published);

        Livewire::actingAs($this->admin)
            ->test(TrashedProjectReports::class)
            ->assertCanSeeTableRecords([$draft])
            ->callTableAction('restore', $draft);

        $this->assertNotSoftDeleted($draft);
    }

    public function test_only_the_office_staff_who_manage_updates_may_delete_or_restore_a_report_or_milestone(): void
    {
        $project = $this->project('P-GATE');
        $report = ProjectReport::query()->create(['company_id' => $project->company_id, 'project_id' => $project->id, 'title' => 'Gate report']);
        $milestone = $project->milestones()->create(['company_id' => $project->company_id, 'title' => 'Gate step', 'sort' => 0]);

        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);

        foreach (['delete', 'restore', 'forceDelete'] as $ability) {
            $this->assertFalse($staff->can($ability, $report), "{$ability} report");
            $this->assertFalse($staff->can($ability, $milestone), "{$ability} milestone");
            $this->assertTrue($this->admin->can($ability, $report), "{$ability} report (admin)");
            $this->assertTrue($this->admin->can($ability, $milestone), "{$ability} milestone (admin)");
        }

        $this->actingAs($staff);
        $this->assertFalse(TrashedProjectReports::canAccess());
        $this->assertFalse(TrashedInvestorDrafts::canAccess());
        $this->assertFalse(TrashedInvestmentProjects::canAccess());
    }

    public function test_a_draft_used_up_by_confirming_it_is_not_kept_in_trash(): void
    {
        $source = file_get_contents(app_path('Services/Investment/InvestorImportService.php'));

        $this->assertStringContainsString('$draft->forceDelete();', $source);
    }

    private function project(string $code): InvestmentProject
    {
        $account = Account::query()->create(['name' => 'Bank '.$code, 'type' => 'bank', 'opening_balance' => 100000]);
        $fundSource = FundSource::query()->create(['name' => 'Main '.$code, 'type' => 'owner_investment', 'account_id' => $account->id]);

        return InvestmentProject::query()->create([
            'company_id' => $this->admin->defaultCompany()->id,
            'project_code' => $code,
            'name' => 'Project '.$code,
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => now()->toDateString(),
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 10,
            'company_share_percent' => 50,
            'payout_fund_source_id' => $fundSource->id,
            'status' => 'running',
        ]);
    }
}
