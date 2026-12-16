<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Investment\GroupPendingSettlementService;
use App\Services\Investment\InvestorGroupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class GroupCatchUpCommandTest extends TestCase
{
    use RefreshDatabase;

    private InvestorGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-04-10 10:00:00');
        $company = Company::query()->create(['name' => 'Catch Co', 'slug' => 'catch-co', 'invoice_prefix' => 'CAT', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        Auth::login($admin);
        $account = Account::query()->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 100000000]);
        FundSource::query()->create(['name' => 'Investor money', 'type' => 'owner_investment', 'account_id' => $account->id]);

        $this->group = InvestorGroup::query()->create(['company_id' => $company->id]);
        app(InvestorGroupService::class)->addMember($this->group, Investor::query()->create(['company_id' => $company->id, 'name' => 'M', 'phone' => '01712345678']), ['amount' => 200000, 'payment_method' => 'bank', 'invested_at' => '2026-04-10'], $admin);
        app(InvestorGroupService::class)->startGroup($this->group, Carbon::parse('2026-04-10'), $admin);
        Carbon::setTestNow('2026-11-24 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->artisan('investments:advance-groups', ['--catch-up' => true, '--dry-run' => true])->expectsOutputToContain('would create 3 project(s)')->assertSuccessful();
        $this->assertSame(1, $this->group->projects()->count());
    }

    public function test_catch_up_creates_every_missing_project_and_old_ones_can_then_be_settled(): void
    {
        $this->artisan('investments:advance-groups', ['--catch-up' => true, '--group' => $this->group->group_code])->assertSuccessful();

        $projects = $this->group->projects()->orderBy('sequence_in_group')->get();
        $this->assertSame([1, 2, 3, 4], $projects->pluck('sequence_in_group')->all());
        $this->assertSame(['closed', 'closed', 'closed', 'running'], $projects->pluck('status')->all());
        $this->assertSame('2026-10-10', $projects[3]->start_date->toDateString());
        $this->assertSame(0, app(GroupPendingSettlementService::class)->candidates($this->group)->count(), 'a group project needs its profit share report first');

        foreach ($projects as $project) {
            \App\Models\ProjectProfitReport::query()->create(['company_id' => $project->company_id, 'project_id' => $project->id, 'purchase_items' => [['label' => 'Goods', 'amount' => 1000000]], 'selling_amount' => 1100000, 'local_items' => []]);
        }

        $this->assertSame(3, app(GroupPendingSettlementService::class)->candidates($this->group)->count());

        // Run again: nothing more to create.
        $this->artisan('investments:advance-groups', ['--catch-up' => true])->assertSuccessful();
        $this->assertSame(4, $this->group->projects()->count());
    }
}
