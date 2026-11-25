<?php

namespace Tests\Feature;

use App\Filament\Resources\InvestorGroups\RelationManagers\ProjectsRelationManager;
use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Investment\GroupPendingSettlementService;
use App\Services\Investment\InvestorGroupCycleService;
use App\Services\Investment\InvestorGroupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class GroupPendingSettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private InvestorGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-01-01 10:00:00');
        $company = Company::query()->create(['name' => 'Pend Co', 'slug' => 'pend-co', 'invoice_prefix' => 'PEN', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        Auth::login($this->admin);
        $account = Account::query()->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 100000000]);
        FundSource::query()->create(['name' => 'Investor money', 'type' => 'owner_investment', 'account_id' => $account->id]);

        $this->group = InvestorGroup::query()->create(['company_id' => $company->id]);
        app(InvestorGroupService::class)->addMember($this->group, Investor::query()->create(['company_id' => $company->id, 'name' => 'Member', 'phone' => '01712345678']), ['amount' => 200000, 'payment_method' => 'bank', 'invested_at' => '2026-01-01'], $this->admin);
        app(InvestorGroupService::class)->startGroup($this->group, Carbon::parse('2026-01-01'), $this->admin);
        $this->group = $this->group->fresh();

        // Two cycles have passed: P1 (Jan–Mar) and P2 (Mar–May) are over.
        Carbon::setTestNow('2026-05-02 10:00:00');
        $cycle = app(InvestorGroupCycleService::class);
        $cycle->advance($this->group, InvestorGroupCycleService::today(), confirmCatchUp: true);
        $cycle->advance($this->group->fresh(), InvestorGroupCycleService::today(), confirmCatchUp: true);

        // A group project is settled only after its profit share report is saved.
        foreach ($this->group->projects()->get() as $project) {
            \App\Models\ProjectProfitReport::query()->create(['company_id' => $company->id, 'project_id' => $project->id, 'purchase_items' => [['label' => 'Goods', 'amount' => 1000000]], 'selling_amount' => 1100000, 'local_items' => []]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_finished_cycles_become_pending_drafts_dated_on_their_end_day_and_nothing_is_confirmed(): void
    {
        $service = app(GroupPendingSettlementService::class);
        $candidates = $service->candidates($this->group);
        $this->assertGreaterThanOrEqual(2, $candidates->count());

        $made = $service->prepare($this->group, [$candidates[0]->id => 5000, $candidates[1]->id => 6000], $this->admin->id);

        $this->assertCount(2, $made);
        $this->assertSame(['draft', 'draft'], $made->pluck('status')->all());
        $this->assertSame($candidates[0]->end_date->toDateString(), $made[0]->settled_at->toDateString());
        $this->assertSame(0, $made[0]->payouts()->where('payment_status', 'paid')->count());
        $this->assertFalse($service->candidates($this->group)->contains('id', $candidates[0]->id));
    }

    public function test_a_blank_project_is_left_for_later_and_nothing_entered_is_refused(): void
    {
        $service = app(GroupPendingSettlementService::class);
        $first = $service->candidates($this->group)->first();

        $made = $service->prepare($this->group, [$first->id => 5000, 999999 => 1], $this->admin->id);
        $this->assertCount(1, $made);

        $this->expectException(ValidationException::class);
        $service->prepare($this->group, [], $this->admin->id);
    }

    public function test_checked_drafts_are_confirmed_together(): void
    {
        $service = app(GroupPendingSettlementService::class);
        $ids = $service->candidates($this->group)->take(2);
        $made = $service->prepare($this->group, [$ids[0]->id => 5000, $ids[1]->id => 6000], $this->admin->id);

        $result = $service->confirmMany($made, $this->admin->id);

        $this->assertSame(['confirmed' => 2, 'skipped' => 0], $result);
        $this->assertSame(['confirmed', 'confirmed'], $made->map(fn ($s) => $s->fresh()->status)->all());
        $this->assertSame(['confirmed' => 0, 'skipped' => 2], $service->confirmMany($made->map->fresh(), $this->admin->id));
    }

    public function test_the_group_page_action_makes_pending_settlements(): void
    {
        $first = app(GroupPendingSettlementService::class)->candidates($this->group)->first();

        Livewire::test(ProjectsRelationManager::class, ['ownerRecord' => $this->group, 'pageClass' => \App\Filament\Resources\InvestorGroups\Pages\ViewInvestorGroup::class])
            ->callTableAction('prepareSettlements', data: ['profit_'.$first->id => 7000])
            ->assertHasNoTableActionErrors();

        $this->assertSame('draft', $first->fresh()->settlement->status);
    }

    public function test_a_user_without_the_settle_permission_does_not_see_the_action(): void
    {
        Auth::login(User::factory()->create(['role' => 'sales_staff', 'is_active' => true]));

        Livewire::test(ProjectsRelationManager::class, ['ownerRecord' => $this->group, 'pageClass' => \App\Filament\Resources\InvestorGroups\Pages\ViewInvestorGroup::class])
            ->assertTableActionHidden('prepareSettlements');
    }

    public function test_one_click_settles_and_confirms_from_the_settlements_list(): void
    {
        $projects = app(GroupPendingSettlementService::class)->candidates();

        Livewire::test(\App\Filament\Resources\ProjectSettlements\Pages\ListProjectSettlements::class)
            ->callAction('settleFinished', data: ['profit_'.$projects[0]->id => 5000, 'confirm_now' => true])
            ->assertHasNoActionErrors();

        $this->assertSame('confirmed', $projects[0]->fresh()->settlement->status);
        $this->assertFalse(app(GroupPendingSettlementService::class)->candidates()->contains('id', $projects[0]->id));
    }
}
