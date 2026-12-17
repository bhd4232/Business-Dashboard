<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Investor;
use App\Models\InvestorGroup;
use App\Models\MobileAppToken;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\Investment\InvestorGroupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The office reads investor groups on the phone (O22): the list with the timeline and one group. */
class MobileAppOfficeGroupsTest extends TestCase
{
    use RefreshDatabase;

    private static int $prefix = 8700;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
    }

    public function test_the_group_list_and_one_group_show_projects_members_and_notes(): void
    {
        $company = $this->imsCompany('Alpha');
        $admin = $this->staffOf($company, 'super_admin');
        [$group, $investor] = $this->runningGroup($company, $admin);

        $headers = $this->bearer($admin);

        $list = $this->getJson('/api/v1/app/office/groups', $headers)->assertOk()
            ->assertJsonPath('items.0.id', $group->id)
            ->assertJsonPath('items.0.status', 'running')
            ->assertJsonPath('items.0.active_members', 2)
            ->assertJsonPath('items.0.active_deposits', '500000.00')
            ->assertJsonPath('items.0.current_project.sequence', 1)
            ->assertJsonCount(1, 'items.0.timeline');
        $this->assertArrayNotHasKey('notes', $list->json('items.0'));
        // CEO-029: the timeline bar carries the project's money, the same as the current project.
        $invested = number_format($group->projects()->first()->totalInvested(), 2, '.', '');
        $this->assertSame($invested, $list->json('items.0.timeline.0.invested'));
        $this->assertSame($invested, $list->json('items.0.current_project.invested'));
        $this->assertNotSame('0.00', $invested);

        $this->getJson("/api/v1/app/office/groups/{$company->id}/{$group->id}", $headers)->assertOk()
            ->assertJsonPath('notes', 'Office only')
            ->assertJsonPath('members.0.name', 'Big')
            ->assertJsonPath('members.0.amount', '300000.00')
            ->assertJsonCount(2, 'members')
            ->assertJsonPath('projects.0.sequence', 1);

        // The project and the investor rows carry the group, for the app's group pages and chips.
        $projectId = $group->projects()->value('id');
        $this->getJson("/api/v1/app/office/projects/{$company->id}/{$projectId}", $headers)->assertOk()
            ->assertJsonPath('group_id', $group->id)
            ->assertJsonPath('sequence', 1);
        $row = collect($this->getJson('/api/v1/app/office/investors', $headers)->assertOk()->json('items'))->firstWhere('id', $investor->id);
        $this->assertSame([['id' => $group->id, 'code' => $group->group_code]], $row['groups']);
    }

    public function test_the_investment_center_counts_running_groups_and_projects_of_open_companies_only(): void
    {
        $alpha = $this->imsCompany('Alpha');
        $gamma = $this->imsCompany('Gamma');
        foreach ([$alpha, $alpha, $gamma] as $company) {
            app(CompanyContext::class)->set($company);
            InvestorGroup::query()->create(['company_id' => $company->id])->forceFill(['status' => 'running'])->save();
        }
        app(CompanyContext::class)->set($alpha);
        InvestorGroup::query()->create(['company_id' => $alpha->id]);
        app(CompanyContext::class)->clear();

        $this->getJson('/api/v1/app/office/investment', $this->bearer($this->staffOf($alpha, 'manager')))
            ->assertOk()
            ->assertJsonPath('running_groups', 2)
            ->assertJsonPath('running_projects', 0);
    }

    public function test_another_companys_group_is_not_found_and_no_permission_is_403(): void
    {
        $alpha = $this->imsCompany('Alpha');
        $beta = $this->imsCompany('Beta');
        $admin = $this->staffOf($alpha, 'super_admin');
        $betaAdmin = $this->staffOf($beta, 'super_admin');
        [$betaGroup] = $this->runningGroup($beta, $betaAdmin);
        UserRole::query()->create(['name' => 'Viewer', 'slug' => 'ims_group_viewer', 'permissions' => ['dashboard.view', 'ims.office.access', 'investments.view'], 'is_active' => true]);
        $admin = $this->staffOf($alpha, 'ims_group_viewer');

        $this->getJson("/api/v1/app/office/groups/{$beta->id}/{$betaGroup->id}", $this->bearer($admin))->assertNotFound();

        app(CompanyContext::class)->set($alpha);
        $alphaGroup = InvestorGroup::query()->create(['company_id' => $alpha->id]);
        app(CompanyContext::class)->clear();
        $this->getJson("/api/v1/app/office/groups/{$alpha->id}/{$betaGroup->id}", $this->bearer($admin))->assertNotFound();
        $this->getJson("/api/v1/app/office/groups/{$alpha->id}/{$alphaGroup->id}", $this->bearer($admin))->assertOk()->assertJsonPath('status', 'open');

        UserRole::query()->create(['name' => 'Office only', 'slug' => 'ims_office_only', 'permissions' => ['dashboard.view', 'ims.office.access'], 'is_active' => true]);
        $headers = $this->bearer($this->staffOf($alpha, 'ims_office_only'));
        $this->getJson('/api/v1/app/office/groups', $headers)->assertStatus(403);
        $this->getJson("/api/v1/app/office/groups/{$alpha->id}/{$alphaGroup->id}", $headers)->assertStatus(403);
    }

    /** @return array{0: InvestorGroup, 1: Investor} */
    private function runningGroup(Company $company, User $admin): array
    {
        app(CompanyContext::class)->set($company);
        $group = InvestorGroup::query()->create(['company_id' => $company->id, 'name' => 'Gadget', 'notes' => 'Office only']);
        $service = app(InvestorGroupService::class);
        $big = Investor::query()->create(['company_id' => $company->id, 'name' => 'Big', 'phone' => '0171'.random_int(1000000, 9999999)]);
        $small = Investor::query()->create(['company_id' => $company->id, 'name' => 'Small', 'phone' => '0181'.random_int(1000000, 9999999)]);
        foreach ([$big, $small] as $person) {
            $person->forceFill(['kyc_status' => Investor::KYC_VERIFIED])->save();
        }
        $service->addMember($group, $small, ['amount' => 200000, 'payment_method' => 'bank', 'invested_at' => now()->toDateString()], $admin);
        $service->addMember($group, $big, ['amount' => 300000, 'payment_method' => 'bank', 'invested_at' => now()->toDateString()], $admin);
        $service->startGroup($group, Carbon::today(), $admin);
        app(CompanyContext::class)->clear();

        return [$group->fresh(), $big];
    }

    private function imsCompany(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name, 'slug' => 'co-'.uniqid(), 'invoice_prefix' => 'G'.(++self::$prefix), 'currency' => 'BDT', 'is_active' => true,
            'ims_enabled' => true, 'ims_domain' => 'ims-'.strtolower($name).'-'.uniqid().'.test',
        ]);
        StorefrontSetting::query()->withoutGlobalScopes()->create(['company_id' => $company->id, 'site_type' => StorefrontSetting::SITE_BLADE]);

        return $company;
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user->fresh();
    }

    /** @return array<string, string> */
    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.MobileAppToken::issue($user, 'test phone')[1], 'Accept' => 'application/json'];
    }
}
