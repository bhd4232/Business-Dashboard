<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\FundSource;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Investment\InvestorGroupService;
use App\Services\Investment\ProjectProfitShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InvestorGroupStartDateAndProfitShareTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-01-01 10:00:00');
        $company = Company::query()->create(['name' => 'Share Co', 'slug' => 'share-co', 'invoice_prefix' => 'SHC', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        Auth::login($this->admin);
        $account = Account::query()->create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => 100000000]);
        FundSource::query()->create(['name' => 'Investor money', 'type' => 'owner_investment', 'account_id' => $account->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function runningGroup(bool $auto): InvestorGroup
    {
        $group = InvestorGroup::query()->create(['company_id' => app(CompanyContext::class)->id()]);
        app(InvestorGroupService::class)->addMember($group, Investor::query()->create(['company_id' => $group->company_id, 'name' => 'Member', 'phone' => '01712345678']), ['amount' => 200000, 'payment_method' => 'bank', 'invested_at' => '2026-01-01'], $this->admin);
        app(InvestorGroupService::class)->startGroup($group, Carbon::parse('2026-01-01'), $this->admin);

        if ($auto) {
            $group->fresh()->update(['auto_cycle' => true]);
        }

        return $group->fresh();
    }

    public function test_start_date_can_be_changed_with_automatic_cycles_on_and_projects_follow(): void
    {
        $group = $this->runningGroup(auto: true);

        $group->update(['running_since' => '2025-12-10']);

        $project = $group->fresh()->projects()->first();
        $this->assertSame('2025-12-10', $project->start_date->toDateString());
        $this->assertSame('2026-02-10', $project->end_date->toDateString());
    }

    public function test_cycle_length_stays_fixed_with_automatic_cycles_on(): void
    {
        $group = $this->runningGroup(auto: true);

        $this->expectException(ValidationException::class);
        $group->update(['cycle_months' => 3]);
    }

    public function test_profit_is_shared_in_one_step_after_the_period_ends(): void
    {
        $group = $this->runningGroup(auto: false);
        $project = $group->projects()->first();
        $service = app(ProjectProfitShareService::class);

        $this->assertFalse($service->canShare($project));

        // Not even after the period ends until the profit share report is saved.
        Carbon::setTestNow('2026-03-02 10:00:00');
        $this->assertFalse($service->canShare($project->fresh()));
        \App\Models\ProjectProfitReport::query()->create(['company_id' => $project->company_id, 'project_id' => $project->id, 'purchase_items' => [['label' => 'Goods', 'amount' => 1000000]], 'selling_amount' => 1100000, 'local_items' => []]);
        Carbon::setTestNow('2026-01-01 10:00:00');

        Carbon::setTestNow('2026-03-02 10:00:00');
        $this->assertTrue($service->canShare($project->fresh()));

        $settlement = $service->share($project->fresh(), 10000, $this->admin->id);

        $this->assertSame('confirmed', $settlement->status);
        $this->assertSame('settled', $project->fresh()->status);
        $this->assertSame(1, $settlement->payouts()->count());
        $this->assertFalse($service->canShare($project->fresh()));
    }
}
